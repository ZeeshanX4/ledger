<?php

namespace Ledger\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Ledger\Database\Factories\JournalLineFactory;

class JournalLine extends Model
{
    /** @use HasFactory<JournalLineFactory> */
    use HasFactory;

    protected static function newFactory(): JournalLineFactory
    {
        return JournalLineFactory::new();
    }

    protected $fillable = [
        'journal_entry_id',
        'account_id',
        'debit',
        'credit',
        'memo',
        'supplier_id',
        'employee_id',
        'reconciled_at',
        'reconciled_by',
    ];

    protected $casts = [
        'debit' => 'decimal:2',
        'credit' => 'decimal:2',
        'reconciled_at' => 'datetime',
    ];

    /**
     * Whether this line has been ticked off against the real statement.
     */
    public function isReconciled(): bool
    {
        return $this->reconciled_at !== null;
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * The supplier a line is for, using the model the application names in
     * ledger.models.supplier.
     *
     * @return BelongsTo<Model, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(config('ledger.models.supplier'), 'supplier_id');
    }

    /**
     * The employee a line is for, using ledger.models.employee.
     *
     * @return BelongsTo<Model, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(config('ledger.models.employee'), 'employee_id');
    }

    /**
     * The amount as it affects this account, positive when the account
     * grows the way its type expects.
     */
    public function signedAmount(): float
    {
        $debit = (float) $this->debit;
        $credit = (float) $this->credit;

        return $this->account->balanceFrom($debit, $credit);
    }
}
