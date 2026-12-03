<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class OperationsController extends Controller
{
    public function index(Request $request): View
    {
        $token = config('paymenthub.api_token');
        $merchant = config('paymenthub.merchant');
        $identity = is_string($token) && strlen($token) >= 32 && is_string($merchant)
            && preg_match('/\A[a-z0-9][a-z0-9_-]{0,63}\z/', $merchant)
            ? hash('sha256', $merchant.':'.$token) : null;
        if ($identity === null || ! hash_equals($identity, (string) $request->session()->get('operations_identity'))) {
            return view('operations.login', ['configured' => $identity !== null]);
        }

        $scope = DB::table('payments')->where('merchant', $merchant);
        $counts = (clone $scope)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $payments = (clone $scope)->leftJoin('payment_outbox', 'payments.id', '=', 'payment_outbox.payment_id')
            ->select('payments.id', 'payments.reference', 'payments.amount_minor', 'payments.currency', 'payments.status', 'payment_outbox.provider')
            ->orderByDesc('payments.created_at')->orderBy('payments.id')->limit(25)->get();
        $runs = DB::table('reconciliation_runs')->where('merchant', $merchant)
            ->select('id', 'batch', 'provider', 'created_at')->orderByDesc('created_at')->orderBy('id')->limit(10)->get();
        $findings = DB::table('reconciliation_findings')->whereIn('run_id', $runs->pluck('id'))
            ->selectRaw('run_id, classification, count(*) as total')->groupBy('run_id', 'classification')->get()->groupBy('run_id');

        return view('operations.dashboard', compact('merchant', 'counts', 'payments', 'runs', 'findings'));
    }

    public function login(Request $request): RedirectResponse
    {
        $request->validate(['password' => ['required', 'string', 'max:512']]);
        $token = config('paymenthub.api_token');
        $merchant = config('paymenthub.merchant');
        if (! is_string($token) || strlen($token) < 32 || ! is_string($merchant)
            || ! preg_match('/\A[a-z0-9][a-z0-9_-]{0,63}\z/', $merchant)
            || ! hash_equals($token, (string) $request->input('password'))) {
            return redirect('/')->withErrors(['password' => 'Invalid credentials or sandbox not configured.']);
        }
        $request->session()->regenerate();
        $request->session()->put('operations_identity', hash('sha256', $merchant.':'.$token));

        return redirect('/');
    }

    public function logout(Request $request): RedirectResponse
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
