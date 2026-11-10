<?php

namespace App\Services\Payment\Gateways;

use App\Contracts\BasePaymentGateway;
use App\Contracts\SupportsSubaccounts;
use App\Enums\PaymentTraceStepEnum;
use App\Enums\PaymentVendorEnum;
use App\Enums\PaymentWebhookTopicEnum;
use App\Enums\StatusTransaction;
use App\Models\PaymentSubaccount;
use App\Models\Transaction;
use App\Models\TransactionGateway;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;

/**
 * Flutterwave Standard, over the v3 API.
 *
 * Amounts go out in major units. Our reference is Flutterwave's tx_ref, and
 * verification is by tx_ref so the callback never has to trust the
 * transaction_id the browser carries back. Webhooks carry the dashboard's
 * "secret hash" in a verif-hash header, compared as-is.
 */
#[Singleton]
class FlutterwaveGatewayService extends BasePaymentGateway implements SupportsSubaccounts
{
    protected const BASE_URL = 'https://api.flutterwave.com/v3';

    public function vendor(): PaymentVendorEnum
    {
        return PaymentVendorEnum::FLUTTERWAVE;
    }

    protected function requiredKeys(): array
    {
        return ['secret', 'webhook_hash'];
    }

    protected function client(): PendingRequest
    {
        return $this->http()
            ->baseUrl(self::BASE_URL)
            ->withToken((string) $this->config('secret'));
    }

    // Actions

    public function initialize(Transaction $transaction): string|array
    {
        return $this->openCheckout($transaction, $this->splitFor($transaction));
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return string|array{url: string, gateway_id: ?string}
     */
    protected function openCheckout(Transaction $transaction, array $extra = []): string|array
    {
        $response = $this->send(PaymentTraceStepEnum::INITIALIZE, 'POST', '/payments', [
            ...$extra,
            'tx_ref' => $transaction->reference,
            'amount' => round((float) $transaction->amount, 2),
            'currency' => $this->currency(),
            'redirect_url' => $this->callbackUrl($transaction),
            'customer' => [
                'email' => $transaction->user->email,
                'name' => $transaction->user->name,
            ],
            'customizations' => [
                'title' => config('app.name'),
                'description' => $transaction->description,
            ],
            'meta' => ['transaction_reference' => $transaction->reference],
        ], $transaction);

        if (! $response?->successful() || $response->json('status') !== 'success') {
            return $this->errorMessage($response);
        }

        return [
            'url' => (string) $response->json('data.link'),
            'gateway_id' => null,
        ];
    }

    public function verify(TransactionGateway $gateway): string|array
    {
        $response = $this->send(PaymentTraceStepEnum::VERIFY, 'GET', '/transactions/verify_by_reference', [
            'tx_ref' => $gateway->transaction->reference,
        ], $gateway->transaction);

        // No charge was ever attempted against the reference — the customer
        // opened the checkout and left. Flutterwave answers that with a 4xx.
        if ($response?->clientError() && ! $response->json('data')) {
            return $this->verification(StatusTransaction::PROCESSING, message: $this->errorMessage($response));
        }

        if (! $response?->successful() || $response->json('status') !== 'success') {
            return $this->errorMessage($response);
        }

        $data = (array) $response->json('data');

        return $this->verification(
            $this->status((string) ($data['status'] ?? '')),
            isset($data['amount']) ? (float) $data['amount'] : null,
            $data['currency'] ?? null,
            $data['id'] ?? null,
            $data['payment_type'] ?? null,
            $this->parseDate($data['created_at'] ?? null),
            $data['processor_response'] ?? null,
            $data,
        );
    }

    public function verifyWebhook(Request $request): bool
    {
        $hash = (string) $request->header('verif-hash');

        return $hash !== '' && hash_equals((string) $this->config('webhook_hash'), $hash);
    }

    public function parseWebhook(Request $request): array
    {
        $event = (string) ($request->input('event') ?? $request->input('event.type'));

        return [
            // Flutterwave sends no event id, but each charge has its own id and a
            // status, which is what a retry repeats.
            'event_key' => $this->bodyKey($request),
            'event_name' => $event ?: null,
            'topic' => match (true) {
                str_starts_with($event, 'charge.') => PaymentWebhookTopicEnum::CHARGE,
                str_contains($event, 'refund') => PaymentWebhookTopicEnum::REFUND,
                default => PaymentWebhookTopicEnum::OTHER,
            },
            'reference' => $request->input('data.tx_ref') ?? $request->input('data.txRef'),
        ];
    }

    public function ping(): ?string
    {
        $response = $this->send(PaymentTraceStepEnum::HEALTH, 'GET', '/balances');

        return $response?->successful() ? null : $this->errorMessage($response);
    }

    public function refund(TransactionGateway $original, Transaction $refund, float $amount, ?string $reason = null): string|array
    {
        if (! $paymentId = $this->paymentId($original)) {
            return 'This payment was never verified with Flutterwave, so there is no charge to refund.';
        }

        $response = $this->send(PaymentTraceStepEnum::REFUND, 'POST', '/transactions/'.rawurlencode($paymentId).'/refund', array_filter([
            'amount' => round($amount, 2),
            'comments' => $reason,
        ]), $refund);

        if (! $response?->successful() || $response->json('status') !== 'success') {
            return $this->errorMessage($response);
        }

        return $this->fromRefund((array) $response->json('data'));
    }

    public function refundStatus(TransactionGateway $refund): string|array
    {
        if (! $refund->gateway_id) {
            return 'Flutterwave never acknowledged this refund.';
        }

        $response = $this->send(PaymentTraceStepEnum::REFUND, 'GET', '/refunds/'.rawurlencode($refund->gateway_id), transaction: $refund->transaction);

        if (! $response?->successful() || $response->json('status') !== 'success') {
            return $this->errorMessage($response);
        }

        return $this->fromRefund((array) $response->json('data'));
    }

    // Subaccounts

    public function banks(): string|array
    {
        $response = $this->send(PaymentTraceStepEnum::SUBACCOUNT, 'GET', '/banks/'.rawurlencode($this->country()));

        if (! $response?->successful() || $response->json('status') !== 'success') {
            return $this->errorMessage($response);
        }

        return collect((array) $response->json('data'))
            ->filter(fn ($bank) => filled($bank['code'] ?? null))
            ->map(fn ($bank) => ['code' => (string) $bank['code'], 'name' => (string) $bank['name']])
            ->values()
            ->all();
    }

    public function createSubaccount(PaymentSubaccount $subaccount): string|array
    {
        $response = $this->send(PaymentTraceStepEnum::SUBACCOUNT, 'POST', '/subaccounts', [
            ...$this->subaccountBody($subaccount),
            'business_mobile' => (string) $subaccount->contact_phone,
            'country' => $this->country(),
        ]);

        if (! $response?->successful() || $response->json('status') !== 'success' || blank($response->json('data.subaccount_id'))) {
            return $this->errorMessage($response);
        }

        return $this->subaccountResult(
            $response->json('data.subaccount_id'),
            $response->json('data.id'),
            $response->json('data.full_name'),
            $response->json('data.bank_name'),
        );
    }

    /**
     * Flutterwave has no on/off switch for a subaccount, so switching one off
     * stays on our side: the site stops naming it on a checkout.
     */
    public function updateSubaccount(PaymentSubaccount $subaccount): string|array
    {
        if (! $subaccount->vendor_record_id) {
            return 'Flutterwave never returned a record id for this subaccount, so it cannot be updated there.';
        }

        $response = $this->send(PaymentTraceStepEnum::SUBACCOUNT, 'PUT', '/subaccounts/'.rawurlencode($subaccount->vendor_record_id), $this->subaccountBody($subaccount));

        if (! $response?->successful() || $response->json('status') !== 'success') {
            return $this->errorMessage($response);
        }

        // The update can answer with nothing but a message, and the code a
        // checkout names never changes, so what is on file stands in.
        return $this->subaccountResult(
            $response->json('data.subaccount_id') ?? $subaccount->subaccount_code,
            $response->json('data.id') ?? $subaccount->vendor_record_id,
            $response->json('data.full_name') ?? $subaccount->account_name,
            $response->json('data.bank_name') ?? $subaccount->bank_name,
        );
    }

    public function splitFields(PaymentSubaccount $subaccount, Transaction $transaction): array
    {
        return ['subaccounts' => [['id' => $subaccount->subaccount_code]]];
    }

    // Tools

    /**
     * The country a subaccount's bank is in.
     */
    protected function country(): string
    {
        return strtoupper((string) config('payments.vendors.flutterwave.country', 'NG'));
    }

    /**
     * @return array<string, mixed>
     */
    protected function subaccountBody(PaymentSubaccount $subaccount): array
    {
        return array_filter([
            'account_bank' => $subaccount->bank_code,
            'account_number' => $subaccount->account_number,
            'business_name' => $subaccount->business_name,
            'business_email' => $subaccount->contact_email,
            'split_type' => 'percentage',
            'split_value' => round((float) $subaccount->platform_percentage / 100, 4),
        ], fn ($value) => $value !== null && $value !== '');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{status: StatusTransaction, refund_id: ?string, message: ?string, raw: array<string, mixed>}
     */
    protected function fromRefund(array $data): array
    {
        return $this->refundResult(
            match (strtolower((string) ($data['status'] ?? ''))) {
                'completed', 'successful' => StatusTransaction::CONFIRMED,
                'failed' => StatusTransaction::FAILED,
                default => StatusTransaction::PROCESSING,
            },
            $data['id'] ?? null,
            $data['status'] ?? null,
            $data,
        );
    }

    protected function status(string $status): StatusTransaction
    {
        return match (strtolower($status)) {
            'successful' => StatusTransaction::CONFIRMED,
            'failed' => StatusTransaction::FAILED,
            'cancelled' => StatusTransaction::CANCELLED,
            default => StatusTransaction::PROCESSING,
        };
    }
}
