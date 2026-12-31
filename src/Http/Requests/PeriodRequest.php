<?php

namespace Ledger\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Ledger\Support\Period;

/**
 * The days a screen covers. Both ends must be real dates from 2000 on: a
 * blank or half-typed end would otherwise widen it to all history. Leaving
 * both out means the last thirty days.
 */
class PeriodRequest extends FormRequest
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
            'from' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'from.date_format' => 'Choose a start date.',
            'from.after_or_equal' => 'Choose a start date from 2000 on.',
            'to.date_format' => 'Choose an end date.',
            'to.after_or_equal' => 'The end date cannot be before the start date.',
        ];
    }

    public function period(): Period
    {
        return new Period(
            $this->validated('from', now()->subDays(29)->toDateString()),
            $this->validated('to', now()->toDateString()),
        );
    }
}
