<?php

namespace App\Http\Controllers\MailClub;

use App\Http\Controllers\Controller;
use App\Models\MailClubEdition;
use App\Models\MailClubFaq;
use App\Models\MailClubItem;
use App\Models\MailClubSetting;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PublicController extends Controller
{
    public function index(Request $request): View
    {
        $settings = MailClubSetting::current();
        $currentEdition = MailClubEdition::query()->current()->first();
        $pastEditions = MailClubEdition::query()->visible()
            ->when($currentEdition, fn ($query) => $query->whereKeyNot($currentEdition->getKey()))
            ->orderByDesc('period_on')->limit(3)->get();

        return view('public.mail-club.index', [
            'settings' => $settings,
            'items' => MailClubItem::query()->active()->get(),
            'faqs' => MailClubFaq::query()->active()->get(),
            'currentEdition' => $currentEdition,
            'pastEditions' => $pastEditions,
            'canSubscribe' => $settings->acceptsSubscriptions(),
            'liveSubscription' => $request->user()?->liveMailClubSubscription(),
        ]);
    }

    public function archive(): View
    {
        $editions = MailClubEdition::query()->visible()->orderByDesc('period_on')->get();
        $current = $editions->first(fn (MailClubEdition $edition) => $edition->is_current && $edition->status->value === 'published');

        return view('public.mail-club.archive', [
            'settings' => MailClubSetting::current(),
            'current' => $current,
            'past' => $editions->where('status.value', 'published')->reject(fn ($edition) => $edition->is($current)),
            'archived' => $editions->where('status.value', 'archived'),
            'unavailable' => $editions->where('status.value', 'unavailable'),
        ]);
    }

    public function show(Request $request, string $slug): View
    {
        $edition = MailClubEdition::query()->visible()->where('slug', $slug)->firstOrFail();
        $settings = MailClubSetting::current();

        return view('public.mail-club.edition', [
            'settings' => $settings,
            'edition' => $edition,
            'canSubscribe' => $settings->acceptsSubscriptions(),
            'liveSubscription' => $request->user()?->liveMailClubSubscription(),
        ]);
    }
}
