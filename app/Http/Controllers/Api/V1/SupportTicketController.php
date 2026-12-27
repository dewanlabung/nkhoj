<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Admin\Models\CustomField;
use App\Domains\Admin\Services\CustomFieldValues;
use App\Models\Support\SupportReply;
use App\Models\Support\SupportTicket;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Support tickets for the Android and iOS apps. Tickets are private to their
 * requester (and staff on the website), so there is no public index/show —
 * only "my tickets", matching how the account's own content works elsewhere.
 */
class SupportTicketController extends ContentController
{
    public function mine(Request $request)
    {
        $query = SupportTicket::where('requester_id', $request->user()->id)->latest('id');
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        return $this->paged($query, fn (SupportTicket $t) => $this->shape($t));
    }

    public function mineShow(Request $request, int $id)
    {
        $ticket = SupportTicket::with(['requester', 'agent', 'replies.user'])->findOrFail($id);
        $this->own($ticket, 'requester_id');

        return $this->one($this->shape($ticket) + [
            'replies' => $ticket->replies->map(fn ($r) => [
                'id' => $r->id, 'body' => $r->body, 'is_staff' => (bool) $r->is_staff,
                'author' => $r->user?->name, 'created_at' => $r->created_at,
            ]),
            'custom_fields' => $this->customFieldsFor($ticket, true),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'subject'  => 'required|string|max:255',
            'body'     => 'required|string|max:5000',
            'priority' => 'nullable|in:low,normal,high,urgent',
        ]);

        $customFieldInput = $request->input('custom_fields', []);
        $errors = CustomFieldValues::validationErrors('support_ticket', $customFieldInput);
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $ticket = DB::transaction(function () use ($request, $data, $customFieldInput) {
            $ticket = SupportTicket::create([
                'requester_id' => $request->user()->id,
                'subject'      => $data['subject'],
                'body'         => $data['body'],
                'priority'     => $data['priority'] ?? 'normal',
                'status'       => 'open',
            ]);
            CustomFieldValues::apply($ticket, 'support_ticket', $customFieldInput);

            return $ticket;
        });

        return $this->one($ticket->only('id'), 201);
    }

    public function reply(Request $request, int $id)
    {
        $ticket = SupportTicket::findOrFail($id);
        $this->own($ticket, 'requester_id');

        $data = $request->validate(['body' => 'required|string|max:5000']);

        $reply = SupportReply::create([
            'ticket_id' => $ticket->id,
            'user_id'   => $request->user()->id,
            'body'      => $data['body'],
            'is_staff'  => false,
        ]);

        return $this->one(['id' => $reply->id], 201);
    }

    private function shape(SupportTicket $t): array
    {
        return [
            'id' => $t->id, 'subject' => $t->subject, 'body' => $t->body,
            'status' => $t->status, 'status_label' => $t->statusLabel(), 'priority' => $t->priority,
            'agent' => $t->agent?->name, 'created_at' => $t->created_at,
        ];
    }

    /**
     * $editable true returns every active field with its definition, for a create/edit screen;
     * false returns only the ones marked "Show on Profile" that have a value, for display.
     */
    private function customFieldsFor(SupportTicket $ticket, bool $editable): array
    {
        if (!$editable) {
            return CustomFieldValues::forDisplay($ticket, 'support_ticket')
                ->map(fn (CustomField $f) => ['id' => $f->id, 'label' => $f->label, 'value' => $f->value])
                ->all();
        }

        $saved = $ticket->customFieldValueMap();

        return CustomField::activeFor('support_ticket')->map(fn (CustomField $f) => [
            'id' => $f->id, 'label' => $f->label, 'type' => $f->type, 'options' => $f->optionList(),
            'is_mandatory' => $f->is_mandatory, 'value' => $saved[$f->id] ?? null,
        ])->all();
    }
}
