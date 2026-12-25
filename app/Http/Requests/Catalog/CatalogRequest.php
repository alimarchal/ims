<?php

namespace App\Http\Requests\Catalog;

use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;

/** Base of the module's form requests: the route permission middleware authorizes, rules whitelist the fields. */
abstract class CatalogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function companyId(): string
    {
        return app(CurrentTenant::class)->companyId() ?? abort(403);
    }

    /** Row of this company only (cross-tenant ids fail validation, the composite FKs are the second line of defence). */
    protected function existsInCompany(string $table): Exists
    {
        return Rule::exists($table, 'id')->where('company_id', $this->companyId());
    }

    /** Same, but only rows still in use (is_active): deactivated master data takes no new work. */
    protected function activeInCompany(string $table): Exists
    {
        return $this->existsInCompany($table)->where('is_active', true);
    }

    protected function uniqueInCompany(string $table, string $column, ?string $ignore = null): Unique
    {
        return Rule::unique($table, $column)->where('company_id', $this->companyId())->ignore($ignore);
    }
}
