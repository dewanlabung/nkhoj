<?php

namespace App\Domains\Admin\Http\Controllers;

use App\Services\CronjobService;
use Illuminate\Http\Request;

class CronjobController extends BaseAdminController
{
    public function index(CronjobService $cron)
    {
        $this->requireAdmin();

        $status = $cron->status();

        return view('admin.cronjob', [
            'status'        => $status,
            'statusMessage' => $cron->statusMessage($status),
            'enabled'       => $cron->enabled(),
            'hash'          => $cron->hash(),
            'lastRun'       => $cron->lastRun(),
            'dailyLastRun'  => $cron->dailyLastRun(),
            'lastTest'      => $cron->lastTest(),
            'tasks'         => $cron->tasks(),
            'cronUrl'       => url('/cronjob.php'),
        ]);
    }

    public function save(Request $request, CronjobService $cron)
    {
        $this->requireAdmin();

        $cron->setEnabled($request->boolean('enabled'));

        return back()->with('success', 'Saved.');
    }

    public function resetKey(CronjobService $cron)
    {
        $this->requireAdmin();

        $cron->resetKey();

        return back()->with('success', 'Key reset — update the command on your server, in cPanel or in Docker.');
    }

    public function testNow(CronjobService $cron)
    {
        $this->requireAdmin();

        try {
            $body = $cron->testRequest();

            return response()->json(['success' => true, 'message' => $body]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }
}
