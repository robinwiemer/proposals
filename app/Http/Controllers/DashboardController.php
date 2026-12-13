<?php
namespace App\Http\Controllers;

use App\Models\{Proposal, ProposalEvent};
use App\Services\Pricing;

class DashboardController extends Controller
{
    public function __invoke(Pricing $pricing)
    {
        $all = Proposal::whereNull('archived_at')->with(['publishedVersion', 'signature'])->get();
        $open = $all->filter(fn ($p) => $p->status === 'open' && !$p->isExpired());
        $accepted = $all->where('status', 'accepted');
        $valueInEurCents = function (Proposal $proposal) use ($pricing): int {
            if ($proposal->displaysContract()) {
                return $proposal->contract_value_eur_cents ?? 0;
            }
            if ($proposal->display_currency !== 'EUR') {
                return 0;
            }
            return $pricing->calculate($proposal->publishedVersion?->snapshot['content'] ?? $proposal->content, $proposal->signature?->selections ?? $proposal->selections ?? [])['periods']['once']['gross'];
        };
        $stats = [
            'open' => $open->count(), 'accepted' => $accepted->count(),
            'pipeline' => $open->sum($valueInEurCents),
            'won' => $accepted->sum($valueInEurCents),
            'rate' => $all->whereIn('status', ['accepted', 'declined'])->count() ? round($accepted->count() / $all->whereIn('status', ['accepted', 'declined'])->count() * 100) : 0,
            'drafts' => $all->where('status', 'draft')->count(),
        ];
        $months = collect(range(5, 0))->map(function ($offset) use ($all) {
            $date = now()->startOfMonth()->subMonths($offset);
            return ['label' => $date->translatedFormat('M'), 'published' => $all->filter(fn ($p) => $p->published_at?->format('Y-m') === $date->format('Y-m'))->count(), 'accepted' => $all->filter(fn ($p) => $p->accepted_at?->format('Y-m') === $date->format('Y-m'))->count()];
        });
        $recent = Proposal::with('customer', 'owner', 'publishedVersion')->whereNull('archived_at')->latest('updated_at')->limit(6)->get();
        $events = ProposalEvent::with('proposal.customer', 'recipient')->where('type', '!=', 'section')->latest('created_at')->limit(8)->get();
        return view('dashboard', compact('stats', 'months', 'recent', 'events', 'pricing'));
    }
}
