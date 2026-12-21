<?php

namespace App\Http\Middleware;

use App\Billing\Billing;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;

class Team
{
    public function handle($request, $next)
    {
        $user = auth()->user();
        $member = DB::table('memberships')->where('user_id', $user->id)->where('active', true)->first();
        if (! $member) {
            auth()->logout();
            $request->session()->invalidate();

            return redirect('/login');
        }
        $w = Workspace::findOrFail($member->workspace_id);
        app()->instance(Workspace::class, $w);
        app()->instance(Billing::class, new Billing($w));
        view()->share(compact('w', 'user', 'member') + ['pending' => $w->rows('service_requests')->where('status', 'New')->count()]);

        return $next($request);
    }
}
