<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\StatusTransferReview;
use App\Traits\WithDynamicModelFormatting;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Unguarded]
class TransactionEvidence extends Model
{
    use WithDynamicModelFormatting;

    /**
     * Laravel would pluralise this to transaction_evidences. The table is named
     * for the word as it is actually written.
     */
    protected $table = 'transaction_evidence';

    protected function casts(): array
    {
        return [
            'claimed_amount' => MoneyCast::class,
            'transfer_date' => 'date',
            'review_status' => StatusTransferReview::class,
            'reviewed_at' => 'datetime',
        ];
    }

    // Relationships

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
