<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SmsLog;
use Illuminate\View\View;

/** The simulated text messages (C06, FR-26), newest first. Admins only. */
class SmsLogController extends Controller
{
    public function index(): View
    {
        return view('admin.sms.index', [
            'messages' => SmsLog::with(['user', 'alert'])->latest('created_at')->latest('sms_log_id')->paginate(25),
        ]);
    }
}
