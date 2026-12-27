<?php

namespace App\Domains\Admin\Http\Controllers;

use App\Domains\Admin\Models\CustomField;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Admin > Customization > Custom Fields: extra fields for users, pages and events. */
class CustomFieldAdminController extends BaseAdminController
{
    public function index()
    {
        $this->requireAdmin();
        return view('admin.custom-fields', [
            'fields' => CustomField::orderBy('field_for')->orderBy('sort_order')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $this->requireAdmin();
        $data = $this->validated($request);
        $max = CustomField::where('field_for', $data['field_for'])->max('sort_order') ?? 0;

        CustomField::create($data + ['sort_order' => $data['sort_order'] ?? $max + 1, 'is_active' => true]);

        return back()->with('success', 'Field added.');
    }

    public function update(Request $request, int $id)
    {
        $this->requireAdmin();
        $field = CustomField::findOrFail($id);
        $field->update($this->validated($request));

        return back()->with('success', 'Field updated.');
    }

    public function toggle(int $id)
    {
        $this->requireAdmin();
        $field = CustomField::findOrFail($id);
        $field->update(['is_active' => !$field->is_active]);

        return back()->with('success', $field->is_active ? 'Field enabled.' : 'Field disabled.');
    }

    public function destroy(int $id)
    {
        $this->requireAdmin();
        $field = CustomField::findOrFail($id);
        // custom_field_values rows cascade-delete with the field (see migration), so saved
        // answers for it go away too — spelled out here since that's not obvious from the UI.
        $field->delete();

        return back()->with('success', 'Field and everyone\'s saved answers for it have been deleted.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'field_for'             => ['required', Rule::in(CustomField::FOR_OPTIONS)],
            'label'                 => 'required|string|max:100',
            'description'           => 'nullable|string|max:255',
            'type'                  => ['required', Rule::in(CustomField::TYPE_OPTIONS)],
            'select_options'        => 'nullable|string|max:2000|required_if:type,select|required_if:type,multiselect',
            'place'                 => 'nullable|string|max:40',
            'length'                => 'required|integer|min:1|max:1000',
            'sort_order'            => 'nullable|integer|min:0|max:65535',
            'is_mandatory'          => 'nullable|boolean',
            'show_in_registration'  => 'nullable|boolean',
            'show_in_profile'       => 'nullable|boolean',
            'show_in_search'        => 'nullable|boolean',
        ]);

        $data['place'] = ($data['place'] ?? null) ?: 'basic';
        foreach (['is_mandatory', 'show_in_registration', 'show_in_profile', 'show_in_search'] as $flag) {
            $data[$flag] = $request->boolean($flag);
        }

        return $data;
    }
}
