<?php

namespace Ledger\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A hand-written journal entry. Every line is either in or out with an
 * amount, the two sides must balance, and nothing can be dated inside a
 * closed period.
 */
class JournalEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'entry_date' => ['required', 'date_format:Y-m-d'],
            'description' => ['required', 'string', 'max:255'],
            'reference' => ['nullable', 'string', 'max:100'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.account_id' => ['required', 'integer', Rule::exists('accounts', 'id')->where('is_group', false)],
            'lines.*.debit' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'lines.*.credit' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'lines.*.memo' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $lockedUntil = config('ledger.locked_until');

            if ($lockedUntil && $this->input('entry_date') <= $lockedUntil) {
                $validator->errors()->add('entry_date', "Accounts are closed up to {$lockedUntil}. Choose a later date.");
            }

            $debits = 0.0;
            $credits = 0.0;

            foreach ((array) $this->input('lines') as $index => $line) {
                $debit = (float) ($line['debit'] ?? 0);
                $credit = (float) ($line['credit'] ?? 0);

                if ($debit > 0 && $credit > 0) {
                    $validator->errors()->add("lines.{$index}.debit", 'A line is either in or out, not both.');
                } elseif ($debit <= 0 && $credit <= 0) {
                    $validator->errors()->add("lines.{$index}.debit", 'Give this line an amount, or remove it.');
                }

                $debits += $debit;
                $credits += $credit;
            }

            if ($validator->errors()->isEmpty() && abs(round($debits - $credits, 2)) >= 0.005) {
                $validator->errors()->add('lines', sprintf(
                    'This does not balance: in comes to %.2f and out to %.2f, a difference of %.2f.',
                    $debits,
                    $credits,
                    abs($debits - $credits),
                ));
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'entry_date.required' => 'Choose a date.',
            'entry_date.date_format' => 'Choose a date.',
            'description.required' => 'Say what this entry is for.',
            'lines.min' => 'An entry needs at least two lines - money has to come from somewhere.',
            'lines.*.account_id.required' => 'Every line needs an account.',
            'lines.*.account_id.exists' => 'Choose an account that can be posted to, not a heading.',
            'lines.*.debit.numeric' => 'Give the amount as a number.',
            'lines.*.credit.numeric' => 'Give the amount as a number.',
        ];
    }
}
