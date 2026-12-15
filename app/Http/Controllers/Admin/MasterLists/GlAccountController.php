<?php

namespace App\Http\Controllers\Admin\MasterLists;

use App\Models\GlAccount;
use App\Models\User;
use App\Services\Finance\GlAccountImporter;
use App\Support\MasterListAccess;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;

/** Finance and administrators manage the GL codes staff pick on requisitions. */
class GlAccountController extends MasterListController
{
    protected static function model(): string
    {
        return GlAccount::class;
    }

    protected static function canManage(?User $user): bool
    {
        return MasterListAccess::canManageGlAccounts($user);
    }

    protected function routePrefix(): string
    {
        return 'admin.gl-accounts';
    }

    protected function view(): string
    {
        return 'admin.master-lists.gl-accounts';
    }

    protected function label(): string
    {
        return 'GL code';
    }

    protected function orderColumn(): string
    {
        return 'code';
    }

    protected function searchColumns(): array
    {
        return ['category', 'description'];
    }

    protected function viewData(): array
    {
        return ['categories' => GlAccount::whereNotNull('category')->distinct()->orderBy('category')->pluck('category')];
    }

    protected function rules(?Model $record): array
    {
        return [
            'code' => ['required', 'string', 'max:50', Rule::unique('gl_accounts', 'code')->ignore($record?->getKey())],
            'name' => ['required', 'string', 'max:190'],
            'category' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    protected function exportColumns(): array
    {
        return [
            'Code' => 'code',
            'Account name' => 'name',
            'Category' => 'category',
            'Description' => 'description',
            'Status' => fn ($g) => $g->is_active ? 'Active' : 'Inactive',
        ];
    }

    public function importTemplate()
    {
        return GlAccountImporter::templateDownload('gl_codes_upload_template.csv');
    }

    /** Add many GL codes from a spreadsheet; nothing is saved if any row has a problem. */
    public function import(Request $request, GlAccountImporter $importer)
    {
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt,xls,xlsx', 'max:10240']]);
        $result = $importer->import(Excel::toArray([], $request->file('file'))[0] ?? []);

        if ($result['errors']) {
            return back()->with('error', 'Nothing was imported. Fix these rows and upload the file again.')->with('import_errors', $result['errors']);
        }

        return back()->with('success', $result['created'].' GL code(s) added.');
    }
}
