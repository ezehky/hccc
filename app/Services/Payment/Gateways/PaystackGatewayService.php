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
use Carbon\CarbonInterface;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;

/**
 * Paystack, over its REST API.
 *
 * Amounts go out in the smallest unit (kobo). Our transaction reference is
 * Paystack's reference, so verification and webhooks both find a row by it.
 * Webhooks are signed with an HMAC-SHA512 of the raw body, keyed with the
 * secret key — there is no separate webhook secret.
 */
#[Singleton]
class PaystackGatewayService extends BasePaymentGateway implements SupportsSubaccounts
{
    protected const BASE_URL = 'https://api.paystack.co';

    public function vendor(): PaymentVendorEnum
    {
        return PaymentVendorEnum::PAYSTACK;
    }

    protected function requiredKeys(): array
    {
        return ['secret'];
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
        $response = $this->send(PaymentTraceStepEnum::INITIALIZE, 'POST', '/transaction/initialize', [
            'email' => $transaction->user->email,
            'amount' => $this->toMinor((float) $transaction->amount),
            'currency' => $this->currency(),
            'reference' => $transaction->reference,
            'callback_url' => $this->callbackUrl($transaction),
            'metadata' => [
                'transaction_reference' => $transaction->reference,
                'cancel_action' => $this->callbackUrl($transaction, cancelled: true),
            ],
            ...$extra,
        ], $transaction);

        if (! $response?->successful() || ! $response->json('status')) {
            return $this->errorMessage($response);
        }

        return [
            'url' => (string) $response->json('data.authorization_url'),
            'gateway_id' => $response->json('data.reference'),
        ];
    }

    public function verify(TransactionGateway $gateway): string|array
    {
        return $this->verifyReference($gateway->transaction->reference, $gateway->transaction);
    }

    /**
     * @return string|array{status: StatusTransaction, amount: ?float, currency: ?string, payment_id: ?string, channel: ?string, paid_at: ?CarbonInterface, message: ?string, raw: array<string, mixed>}
     */
    protected function verifyReference(string $reference, ?Transaction $transaction = null): string|array
    {
        $response = $this->send(PaymentTraceStepEnum::VERIFY, 'GET', '/transaction/verify/'.rawurlencode($reference), transaction: $transaction);

        if (! $response?->successful() || ! $response->json('status')) {
            return $this->errorMessage($response);
        }

        $data = (array) $response->json('data');

        return $this->verification(
            $this->status((string) ($data['status'] ?? '')),
            $this->fromMinor($data['amount'] ?? null),
            $data['currency'] ?? null,
            $data['id'] ?? null,
            $data['channel'] ?? null,
            $this->parseDate($data['paid_at'] ?? null),
            $data['gateway_response'] ?? null,
            $data,
        );
    }

    public function verifyWebhook(Request $request): bool
    {
        $signature = (string) $request->header('x-paystack-signature');

        return $signature !== ''
            && hash_equals(hash_hmac('sha512', $request->getContent(), (string) $this->config('secret')), $signature);
    }

    public function parseWebhook(Request $request): array
    {
        $event = (string) $request->input('event');

        return [
            'event_key' => $this->bodyKey($request),
            'event_name' => $event ?: null,
            'topic' => match (true) {
                str_starts_with($event, 'charge.') => PaymentWebhookTopicEnum::CHARGE,
                str_starts_with($event, 'refund.') => PaymentWebhookTopicEnum::REFUND,
                default => PaymentWebhookTopicEnum::OTHER,
            },
            'reference' => $request->input('data.reference') ?? $request->input('data.transaction_reference'),
        ];
    }

    public function ping(): ?string
    {
        $response = $this->send(PaymentTraceStepEnum::HEALTH, 'GET', '/balance');

        return $response?->successful() ? null : $this->errorMessage($response);
    }

    public function refund(TransactionGateway $original, Transaction $refund, float $amount, ?string $reason = null): string|array
    {
        $response = $this->send(PaymentTraceStepEnum::REFUND, 'POST', '/refund', array_filter([
            'transaction' => $original->transaction->reference,
            'amount' => $this->toMinor($amount),
            'merchant_note' => $reason,
        ]), $refund);

        if (! $response?->successful() || ! $response->json('status')) {
            return $this->errorMessage($response);
        }

        return $this->fromRefund((array) $response->json('data'));
    }

    public function refundStatus(TransactionGateway $refund): string|array
    {
        if (! $refund->gateway_id) {
            return 'Paystack never acknowledged this refund.';
        }

        $response = $this->send(PaymentTraceStepEnum::REFUND, 'GET', '/refund/'.rawurlencode($refund->gateway_id), transaction: $refund->transaction);

        if (! $response?->successful() || ! $response->json('status')) {
            return $this->errorMessage($response);
        }

        return $this->fromRefund((array) $response->json('data'));
    }

    // Subaccounts

    public function banks(): string|array
    {
        $response = $this->send(PaymentTraceStepEnum::SUBACCOUNT, 'GET', '/bank', [
            'currency' => $this->currency(),
            'perPage' => 100,
        ]);

        if (! $response?->successful() || ! $response->json('status')) {
            return $this->errorMessage($response);
        }

        return collect((array) $response->json('data'))
            ->filter(fn ($bank) => filled($bank['code'] ?? null) && ($bank['active'] ?? true))
            ->map(fn ($bank) => ['code' => (string) $bank['code'], 'name' => (string) $bank['name']])
            ->values()
            ->all();
    }

    public function createSubaccount(PaymentSubaccount $subaccount): string|array
    {
        $response = $this->send(PaymentTraceStepEnum::SUBACCOUNT, 'POST', '/subaccount', $this->subaccountBody($subaccount));

        return $this->fromSubaccount($response);
    }

    public function updateSubaccount(PaymentSubaccount $subaccount): string|array
    {
        $response = $this->send(PaymentTraceStepEnum::SUBACCOUNT, 'PUT', '/subaccount/'.rawurlencode($subaccount->subaccount_code), [
            ...$this->subaccountBody($subaccount),
            'active' => $subaccount->status->isActive(),
        ]);

        return $this->fromSubaccount($response);
    }

    /**
     * The split itself is set on the subaccount, so naming it is enough.
     * Paystack's own fee is borne by the main account, its default.
     */
    public function splitFields(PaymentSubaccount $subaccount, Transaction $transaction): array
    {
        return ['subaccount' => $subaccount->subaccount_code];
    }

    // Tools

    /**
     * @return array<string, mixed>
     */
    protected function subaccountBody(PaymentSubaccount $subaccount): array
    {
        return array_filter([
            'business_name' => $subaccount->business_name,
            'settlement_bank' => $subaccount->bank_code,
            'account_number' => $subaccount->account_number,
            'percentage_charge' => (float) $subaccount->platform_percentage,
            'description' => $subaccount->description,
            'primary_contact_email' => $subaccount->contact_email,
            'primary_contact_phone' => $subaccount->contact_phone,
        ], fn ($value) => $value !== null && $value !== '');
    }

    /**
     * @return string|array{subaccount_code: string, vendor_record_id: ?string, account_name: ?string, bank_name: ?string}
     */
    protected function fromSubaccount(?Response $response): string|array
    {
        if (! $response?->successful() || ! $response->json('status') || blank($response->json('data.subaccount_code'))) {
            return $this->errorMessage($response);
        }

        return $this->subaccountResult(
            $response->json('data.subaccount_code'),
            $response->json('data.id'),
            $response->json('data.account_name'),
            $response->json('data.settlement_bank'),
        );
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{status: StatusTransaction, refund_id: ?string, message: ?string, raw: array<string, mixed>}
     */
    protected function fromRefund(array $data): array
    {
        return $this->refundResult(
            match ((string) ($data['status'] ?? '')) {
                'processed' => StatusTransaction::CONFIRMED,
                'failed' => StatusTransaction::FAILED,
                default => StatusTransaction::PROCESSING,
            },
            $data['id'] ?? null,
            $data['status'] ?? null,
            $data,
        );
    }

    /**
     * Paystack's statuses, onto ours. "abandoned" is not final on Paystack's
     * side — the customer can come back to the same checkout — so it stays
     * PROCESSING until the reconcile sweep decides it has been long enough.
     * A reversed charge never landed, which for a checkout is a failure.
     */
    protected function status(string $status): StatusTransaction
    {
        return match ($status) {
            'success' => StatusTransaction::CONFIRMED,
            'failed', 'reversed' => StatusTransaction::FAILED,
            default => StatusTransaction::PROCESSING,
        };
    }
}
