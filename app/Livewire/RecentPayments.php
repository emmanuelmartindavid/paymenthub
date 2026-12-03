<?php

namespace App\Livewire;

use App\Domain\Payments\PaymentStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Livewire\Component;

final class RecentPayments extends Component
{
    public string $status = '';

    public function render(): View
    {
        $token = config('paymenthub.api_token');
        $merchant = config('paymenthub.merchant');
        abort_unless(is_string($token) && strlen($token) >= 32
            && is_string($merchant) && preg_match('/\A[a-z0-9][a-z0-9_-]{0,63}\z/', $merchant)
            && hash_equals(hash('sha256', $merchant.':'.$token), (string) session('operations_identity')), 403);

        $query = DB::table('payments')->where('payments.merchant', $merchant)
            ->leftJoin('payment_outbox', 'payments.id', '=', 'payment_outbox.payment_id')
            ->select('payments.id', 'payments.reference', 'payments.amount_minor', 'payments.currency', 'payments.status', 'payment_outbox.provider');
        if ($this->status !== '') {
            abort_unless(PaymentStatus::tryFrom($this->status) !== null, 422);
            $query->where('payments.status', $this->status);
        }

        return view('livewire.recent-payments', [
            'payments' => $query->orderByDesc('payments.created_at')->orderBy('payments.id')->limit(25)->get(),
        ]);
    }
}
