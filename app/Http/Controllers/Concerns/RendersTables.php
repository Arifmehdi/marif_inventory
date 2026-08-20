<?php

namespace App\Http\Controllers\Concerns;

use App\Facades\Setting;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Shared shape for the module screens.
 *
 * Every module renders the same Inertia page and varies only its columns,
 * rows, form fields and summary tiles, so the tables and the create/edit
 * dialogs look and behave identically without a bespoke component per module.
 */
trait RendersTables
{
    /**
     * @param  list<array{key: string, label: string, align?: string, type?: string}>  $columns
     * @param  LengthAwarePaginator<int, mixed>  $rows
     * @param  list<array{label: string, value: string}>  $summary
     * @param  array<string, mixed>  $filters
     * @param  list<array<string, mixed>>  $fields
     * @param  array{store?: string, update?: string, destroy?: string}  $routes
     */
    protected function table(
        string $title,
        string $description,
        array $columns,
        LengthAwarePaginator $rows,
        array $summary = [],
        array $filters = [],
        string $searchPlaceholder = 'Search',
        array $fields = [],
        array $routes = [],
        ?string $managePermission = null,
        string $recordLabel = 'record',
        ?string $createUrl = null,
        ?string $createPermission = null,
    ): Response {
        $canManage = $managePermission !== null
            && Auth::user()?->can($managePermission) === true;

        // Documents are created on their own page rather than in a dialog,
        // so they pass a URL instead of a field schema.
        $canCreate = $createPermission !== null
            && Auth::user()?->can($createPermission) === true;

        return Inertia::render('modules/list', [
            'createUrl' => $canCreate ? $createUrl : null,
            'title' => $title,
            'description' => $description,
            'columns' => $columns,
            'rows' => $rows,
            'summary' => $summary,
            'filters' => $filters,
            'searchPlaceholder' => $searchPlaceholder,
            'currency' => Setting::string('localisation.currency_symbol'),
            'fields' => $fields,
            'routes' => $routes,
            'canManage' => $canManage,
            'recordLabel' => $recordLabel,
        ]);
    }

    /**
     * @return array{key: string, label: string, align: string, type: string}
     */
    protected function column(string $key, string $label, string $type = 'text', string $align = 'left'): array
    {
        return compact('key', 'label', 'type', 'align');
    }

    /**
     * A single input in the create/edit dialog.
     *
     * @param  list<array{value: string|int, label: string}>  $options
     * @return array<string, mixed>
     */
    protected function field(
        string $key,
        string $label,
        string $type = 'text',
        bool $required = false,
        array $options = [],
        ?string $help = null,
        ?string $placeholder = null,
        string $width = 'full',
    ): array {
        return compact('key', 'label', 'type', 'required', 'options', 'help', 'placeholder', 'width');
    }

    /**
     * Build select options from any iterable of objects exposing the two keys.
     *
     * @param  iterable<object>  $models
     * @return list<array{value: string|int, label: string}>
     */
    protected function options(iterable $models, string $labelKey = 'name', string $valueKey = 'id'): array
    {
        $options = [];

        foreach ($models as $model) {
            $options[] = [
                'value' => $model->{$valueKey},
                'label' => (string) $model->{$labelKey},
            ];
        }

        return $options;
    }

    /**
     * @param  list<string>  $values
     * @return list<array{value: string|int, label: string}>
     */
    protected function enumOptions(array $values): array
    {
        return array_map(fn (string $value) => [
            'value' => $value,
            'label' => ucfirst(str_replace('_', ' ', $value)),
        ], $values);
    }

    /**
     * @return array{label: string, value: string}
     */
    protected function tile(string $label, string $value): array
    {
        return compact('label', 'value');
    }

    protected function money(float $value): string
    {
        return number_format($value, 2);
    }

    /** Trim trailing zeros so quantities read as 12 rather than 12.0000. */
    protected function qty(float $value): string
    {
        return rtrim(rtrim(number_format($value, 4, '.', ','), '0'), '.');
    }
}
