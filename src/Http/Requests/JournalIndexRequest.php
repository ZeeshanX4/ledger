<?php

namespace Ledger\Http\Requests;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Ledger\Models\JournalEntry;

/**
 * The journal's period, filter (all, by hand, from documents), search,
 * sort and page.
 */
class JournalIndexRequest extends PeriodRequest
{
    /** The columns the list sorts by, and what each sorts on. */
    public const SORTS = ['date' => 'entry_date', 'description' => 'description'];

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'show' => ['sometimes', Rule::in(['all', 'manual', 'derived'])],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'sort' => ['sometimes', Rule::in(array_keys(self::SORTS))],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    /**
     * @return Builder<JournalEntry>
     */
    public function filtered(): Builder
    {
        $period = $this->period();
        $show = $this->validated('show', 'all');
        $search = trim((string) $this->validated('search', ''));

        return JournalEntry::query()
            ->whereBetween('entry_date', [$period->from, $period->to])
            ->when($show === 'manual', fn ($query) => $query->where('is_manual', true))
            ->when($show === 'derived', fn ($query) => $query->where('is_manual', false))
            ->when($search !== '', function ($query) use ($search): void {
                $term = '%'.$search.'%';

                $query->where(fn ($inner) => $inner->where('description', 'like', $term)
                    ->orWhere('reference', 'like', $term)
                    ->orWhereHas('lines', fn ($lines) => $lines->where('memo', 'like', $term))
                    ->orWhereHas('lines.account', fn ($accounts) => $accounts->where('name', 'like', $term)->orWhere('code', 'like', $term)));
            });
    }

    /**
     * @return Builder<JournalEntry>
     */
    public function sorted(): Builder
    {
        $direction = $this->validated('direction', 'desc');

        return $this->filtered()
            ->orderBy(self::SORTS[$this->validated('sort', 'date')], $direction)
            ->orderBy('id', $direction);
    }

    /**
     * @return array{show: string, search: string, sort: string, direction: string}
     */
    public function filters(): array
    {
        return [
            'show' => $this->validated('show', 'all'),
            'search' => (string) $this->validated('search', ''),
            'sort' => $this->validated('sort', 'date'),
            'direction' => $this->validated('direction', 'desc'),
        ];
    }
}
