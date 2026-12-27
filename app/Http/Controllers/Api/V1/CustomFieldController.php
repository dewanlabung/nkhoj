<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Admin\Models\CustomField;
use App\Domains\Admin\Services\CustomFieldValues;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Admin-defined extra fields for a user, a page or an event, for the apps. */
class CustomFieldController extends ContentController
{
    public function index(Request $request)
    {
        $data = $request->validate(['for' => [Rule::in(CustomField::FOR_OPTIONS)]]);
        $fieldFor = $data['for'] ?? 'user';

        $fields = CustomField::activeFor($fieldFor)->map(fn (CustomField $f) => [
            'id' => $f->id, 'label' => $f->label, 'description' => $f->description,
            'type' => $f->type, 'options' => $f->optionList(), 'place' => $f->place,
            'length' => $f->length, 'is_mandatory' => $f->is_mandatory,
            'show_in_registration' => $f->show_in_registration, 'show_in_search' => $f->show_in_search,
        ]);

        return response()->json(['data' => $fields]);
    }

    /** The signed-in member's own saved values for their user custom fields, with the field definitions. */
    public function mine(Request $request)
    {
        $user = $request->user();
        $saved = $user->customFieldValueMap();

        $fields = CustomField::activeFor('user')->map(fn (CustomField $f) => [
            'id' => $f->id, 'label' => $f->label, 'type' => $f->type, 'options' => $f->optionList(),
            'is_mandatory' => $f->is_mandatory, 'value' => $saved[$f->id] ?? null,
        ]);

        return response()->json(['data' => $fields]);
    }

    public function updateMine(Request $request)
    {
        $data = $request->validate(['fields' => 'required|array']);

        CustomFieldValues::save($request->user(), 'user', $data['fields']);

        return $this->mine($request);
    }
}
