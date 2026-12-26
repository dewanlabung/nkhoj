<?php

namespace App\Domains\Newsletter\Http\Controllers\Admin;

use App\Domains\Admin\Http\Controllers\BaseAdminController;
use App\Models\Core\NewsletterSubscriber;
use App\Models\Core\NewsletterTemplate;
use App\Models\EmailCampaign;
use App\Services\Newsletter\Mailing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NewsletterAdminController extends BaseAdminController
{
    public function __construct(private Mailing $mailing) {}

    public function campaigns()
    {
        $this->requireAdmin();
        $audiences = $this->mailing->audiences();

        return view('admin.newsletter-campaigns', [
            'audiences' => $audiences,
            'counts'    => collect($audiences)->except('groups')->map(fn ($label, $key) => $this->mailing->count($key))->all(),
            'roleCounts' => collect(Mailing::ROLES)->map(fn ($label, $role) => $this->mailing->count('groups', [$role]))->all(),
            'templates' => NewsletterTemplate::orderBy('name')->get(['id', 'name', 'subject', 'html_content']),
            'history'   => EmailCampaign::latest('id')->paginate(10),
            'perMinute' => $this->mailing->perMinute(),
            'mailReady' => $this->mailing->mailReady(),
            'subscribers' => NewsletterSubscriber::where('is_active', true)->count(),
        ]);
    }

    /** Sends a test to one address, or queues the newsletter. */
    public function createCampaign(Request $request)
    {
        $this->requireAdmin();
        $test = $request->boolean('is_test');
        $data = $request->validate([
            'subject'          => 'required|string|max:255',
            'html_content'     => 'required|string|max:200000',
            'recipient_filter' => 'required|in:' . implode(',', array_keys($this->mailing->audiences())),
            'roles'            => 'array',
            'roles.*'          => 'in:' . implode(',', array_keys(Mailing::ROLES)),
            'test_email'       => ($test ? 'required' : 'nullable') . '|email|max:255',
        ]);

        if (!$this->mailing->mailReady()) {
            return back()->withInput()->with('error', 'Email is not set up yet. Add your mail server in Settings, then try again.');
        }

        if ($test) {
            try {
                $this->mailing->deliver($data['test_email'], '[TEST] ' . $data['subject'], $data['html_content']);
            } catch (\Throwable $e) {
                report($e);
                return back()->withInput()->with('error', 'The test email could not be sent: ' . $e->getMessage());
            }
            return back()->withInput()->with('success', "Test email sent to {$data['test_email']}.");
        }

        $roles = $data['roles'] ?? [];
        if ($data['recipient_filter'] === 'groups' && !$roles) {
            return back()->withInput()->with('error', 'Choose at least one user group.');
        }
        if (!$this->mailing->count($data['recipient_filter'], $roles)) {
            return back()->withInput()->with('error', 'Nobody is in that audience.');
        }

        $campaign = new EmailCampaign();
        $campaign->forceFill([
            'subject' => $this->mailing->fill($data['subject']),
            'html_content' => $data['html_content'],
            'text_content' => $this->mailing->text($data['html_content']),
            'recipient_filter' => $data['recipient_filter'],
            'audience_roles' => $data['recipient_filter'] === 'groups' ? implode(',', $roles) : null,
            'total_recipients' => 0,
            'status' => 'draft',
        ])->save();
        $total = $this->mailing->queue($campaign, $roles);

        return redirect('/admin/newsletter/campaigns')->with('success', "Newsletter queued for {$total} people.");
    }

    /** Starts a draft, or resends nothing: each address is queued only once. */
    public function sendCampaign($id)
    {
        $this->requireAdmin();
        $campaign = EmailCampaign::findOrFail($id);
        abort_unless($campaign->status === 'draft', 422, 'Only a draft can be sent.');
        $total = $this->mailing->queue($campaign, array_filter(explode(',', (string) $campaign->audience_roles)));

        return back()->with('success', "Newsletter queued for {$total} people.");
    }

    /** Called by the open page, so sending moves even without a cron job. */
    public function sendNextBatch($id)
    {
        $this->requireAdmin();
        $this->mailing->sendBatch();

        return $this->campaignStatus($id);
    }

    public function campaignStatus($id)
    {
        $this->requireAdmin();
        $campaign = EmailCampaign::findOrFail($id);

        return response()->json($campaign->only('id', 'status', 'sent_count', 'failed_count', 'total_recipients'));
    }

    public function speed(Request $request)
    {
        $this->requireAdmin();
        $this->mailing->setPerMinute((int) $request->validate(['per_minute' => 'required|integer|min:1|max:100'])['per_minute']);

        return back()->with('success', 'Sending speed saved.');
    }

    /** Deleting a newsletter that is still going out stops it. */
    public function deleteCampaign($id)
    {
        $this->requireAdmin();
        EmailCampaign::findOrFail($id)->delete();
        DB::table('newsletter_deliveries')->where('campaign_id', $id)->delete();

        return back()->with('success', 'Newsletter deleted.');
    }
}
