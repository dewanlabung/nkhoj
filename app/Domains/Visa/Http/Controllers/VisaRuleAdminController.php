<?php

namespace App\Domains\Visa\Http\Controllers;

use App\Domains\Admin\Http\Controllers\BaseAdminController;
use App\Domains\Notification\Models\Notification;
use App\Domains\Visa\Models\VisaProfile;
use App\Domains\Visa\Models\VisaProposal;
use App\Domains\Visa\Models\VisaQuiz;
use App\Domains\Visa\Models\VisaRule;
use App\Domains\Visa\Models\VisaType;
use App\Domains\Visa\Services\VisaUpdateWriter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Path rules, and the AI's suggestions waiting for review. */
class VisaRuleAdminController extends BaseAdminController
{
    public function rules()
    {
        $this->requireAdmin();

        return view('admin.visa.rules', ['rules' => VisaRule::orderBy('from_code')->orderBy('to_code')->get(), 'codes' => VisaType::orderBy('sort')->pluck('code')]);
    }

    public function saveRule(Request $request, ?int $id = null)
    {
        $this->requireAdmin();
        $rule = $id ? VisaRule::findOrFail($id) : new VisaRule();
        $codes = Rule::in(VisaType::pluck('code'));
        $data = $request->validate([
            'from_code'  => ['required', $codes],
            'to_code'    => ['required', $codes, 'different:from_code', Rule::unique('visa_rules')->where('from_code', $request->input('from_code'))->ignore($id)],
            'status'     => ['required', Rule::in(array_keys(VisaRule::STATUSES))],
            'min_months' => 'required|integer|min:0|max:600',
            'conditions' => 'nullable|string|max:3000',
            'source_url' => 'nullable|url:http,https|max:500',
            'checked_on' => 'nullable|date|before_or_equal:tomorrow',
        ]);
        $rule->fill($data + ['is_active' => $request->boolean('is_active')])->save();

        return redirect('/admin/visa/rules')->with('success', "{$rule->from_code} → {$rule->to_code} saved.");
    }

    public function deleteRule(int $id)
    {
        $this->requireAdmin();
        VisaRule::findOrFail($id)->delete();

        return back()->with('success', 'Rule deleted.');
    }

    public function updates()
    {
        $this->requireAdmin();

        return view('admin.visa.updates', [
            'proposals' => VisaProposal::latest('id')->limit(30)->get(),
            'codes'     => VisaType::orderBy('sort')->pluck('code'),
        ]);
    }

    public function read(Request $request, VisaUpdateWriter $writer)
    {
        $this->requireAdmin();
        $data = $request->validate([
            'visa_code'    => ['required', Rule::in(VisaType::pluck('code'))],
            'source_label' => 'required|string|max:200',
            'source_url'   => 'nullable|url:http,https|max:500',
            'pdf'          => 'nullable|file|mimes:pdf|max:14000|required_without:text',
            'text'         => 'nullable|string|max:100000',
        ]);
        set_time_limit(180);
        try {
            $pdf = $request->hasFile('pdf') ? file_get_contents($request->file('pdf')->getRealPath()) : null;
            $items = $writer->propose(VisaType::where('code', $data['visa_code'])->firstOrFail(), $data['text'] ?? '', $pdf);
        } catch (\RuntimeException $e) {
            return back()->withInput()->withErrors(['pdf' => $e->getMessage()]);
        }
        $proposal = VisaProposal::create([
            'visa_code' => $data['visa_code'], 'source_label' => $data['source_label'], 'source_url' => $data['source_url'] ?? null,
            'items' => $items, 'created_by' => auth()->id(),
        ]);

        return redirect("/admin/visa/updates/{$proposal->id}");
    }

    public function review(int $id)
    {
        $this->requireAdmin();

        return view('admin.visa.review', ['proposal' => VisaProposal::findOrFail($id)]);
    }

    public function decide(Request $request, int $id)
    {
        $this->requireAdmin();
        $data = $request->validate([
            'action' => 'required|in:apply,reject', 'accept' => 'nullable|array', 'accept.*' => 'integer',
            'value' => 'nullable|array', 'value.*' => 'nullable|string|max:20000',
        ]);

        return DB::transaction(function () use ($request, $data, $id) {
            $proposal = VisaProposal::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($proposal->status !== 'pending') {
                return back()->with('error', 'Already decided.');
            }
            if ($data['action'] === 'reject') {
                $proposal->update(['status' => 'rejected', 'decided_at' => now()]);

                return redirect('/admin/visa/updates')->with('success', 'Suggestion rejected.');
            }
            // Only a person who says they compared it with the source can mark it as checked.
            $checked = $request->boolean('verified') ? now()->toDateString() : null;
            $type = VisaType::where('code', $proposal->visa_code)->firstOrFail();
            $done = 0;
            foreach ($proposal->items as $i => $item) {
                if (!in_array($i, array_map('intval', $data['accept'] ?? []), true)) {
                    continue;
                }
                $value = trim($data['value'][$i] ?? $item['value']);
                if ($item['kind'] === 'field') {
                    $type->fill([$item['field'] => $value, 'checked_on' => $checked, 'source_url' => $proposal->source_url ?: $type->source_url])->save();
                } elseif ($item['kind'] === 'rule') {
                    VisaRule::updateOrCreate(['from_code' => $item['from'], 'to_code' => $item['to']], [
                        'status' => $item['status'], 'min_months' => $item['min_months'], 'conditions' => $value,
                        'source_url' => $proposal->source_url, 'checked_on' => $checked, 'is_active' => true,
                    ]);
                } elseif ($questions = VisaQuiz::parse($value)) {
                    // A new test stays hidden until the admin has looked at it and switched it on.
                    VisaQuiz::create([
                        'slug' => Str::lower($type->code) . '-' . Str::lower(Str::random(6)), 'title' => $item['title'], 'visa_code' => $type->code,
                        'pass_score' => $item['pass_score'], 'questions' => $questions, 'source_url' => $proposal->source_url, 'checked_on' => $checked,
                    ]);
                } else {
                    continue;
                }
                $done++;
            }
            if (!$done) {
                return back()->with('error', 'Tick at least one change that can be applied.');
            }
            $proposal->update(['status' => 'applied', 'decided_at' => now()]);

            if ($checked && $request->boolean('notify')) {
                foreach (VisaProfile::where('visa_code', $type->code)->where('remind', true)->pluck('user_id') as $userId) {
                    Notification::create(['user_id' => $userId, 'type' => 'visa', 'data' => ['message' => "{$type->code} भिसाको जानकारी अपडेट भयो", 'url' => "/visa/{$type->code}"]]);
                }
            }

            return redirect('/admin/visa/updates')->with('success', "Applied {$done} " . ($done === 1 ? 'change' : 'changes') . ($checked ? '.' : ', not marked as checked.'));
        });
    }
}
