<?php

namespace Ledger\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Ledger\Models\Account;

/**
 * An account in the chart. Shape: contracts/account.json.
 *
 * @mixin Account
 */
class AccountResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => (string) $this->code,
            'name' => $this->name,
            'type' => $this->type->value,
            'parent_id' => $this->parent_id,
            'is_group' => (bool) $this->is_group,
            'is_payment_account' => (bool) $this->is_payment_account,
            'is_card' => $this->isCreditAccount(),
            'statement_day' => $this->statement_day,
            'debit_day' => $this->debit_day,
            'debit_month_offset' => $this->debit_month_offset,
            'debit_working_days' => $this->debit_working_days,
            'next_direct_debit' => $this->directDebitDate()?->toDateString(),
            'description' => $this->description,
            'active' => (bool) $this->active,
        ];
    }
}
