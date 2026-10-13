<?php

use App\Models\Society;
use App\Services\ParishContentService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('layouts::site')] class extends Component
{
    public Society $society;

    public function mount(Society $society): void
    {
        abort_unless($society->status->isActive(), 404);

        $this->society = $society;

        kSetSiteTitle('societies', $society->name);
    }

    /**
     * Executives are public by their office only - name and role, nothing else.
     */
    #[Computed]
    public function executives(): Collection
    {
        return $this->society->officers()->active()->with('user:id,name')->get();
    }

    #[Computed]
    public function notices(): Collection
    {
        return app(ParishContentService::class)->notices($this->society->id)->limit(4)->get();
    }

    #[Computed]
    public function events(): Collection
    {
        return app(ParishContentService::class)->upcomingEvents()->where('society_id', $this->society->id)->limit(4)->get();
    }
};
?>

<div>
    <x-parish.page-intro :eyebrow="$society->society_group->label()" :title="$society->name" :crumbs="[__('Societies') => route('societies')]">
        {{ $society->summary }}
        @if ($society->public_contact)
            <x-slot:actions>
                <flux:button :href="route('contact')" variant="primary" icon="envelope" wire:navigate>{{ __('Contact society') }}</flux:button>
            </x-slot:actions>
        @endif
    </x-parish.page-intro>

    <div class="mx-auto grid w-full max-w-6xl gap-8 px-4 py-12 sm:px-6 lg:grid-cols-3">
        <div class="space-y-10 lg:col-span-2">
            @if ($society->description)
                <div class="text-[15px] leading-relaxed whitespace-pre-line text-slate-700 dark:text-slate-300">{{ $society->description }}</div>
            @endif

            <section>
                <h2 class="font-heading text-xl font-bold text-ink dark:text-white">{{ __('Announcements') }}</h2>
                @forelse ($this->notices as $notice)
                    <a href="{{ route('notices.show', $notice->slug) }}" wire:navigate class="mt-3 block rounded-xl border border-slate-200 bg-white px-4 py-3 hover:border-lime-400 dark:border-white/10 dark:bg-slate-900">
                        <span class="font-medium text-ink dark:text-white">{{ $notice->title }}</span>
                    </a>
                @empty
                    <p class="mt-2 text-sm text-slate-500">{{ __('No announcements right now.') }}</p>
                @endforelse
            </section>

            @if ($this->events->isNotEmpty())
                <section>
                    <h2 class="font-heading text-xl font-bold text-ink dark:text-white">{{ __('Upcoming activities') }}</h2>
                    @foreach ($this->events as $event)
                        <a href="{{ route('events.show', $event) }}" wire:navigate class="mt-3 flex justify-between rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm dark:border-white/10 dark:bg-slate-900">
                            <span class="font-medium text-ink dark:text-white">{{ $event->title }}</span>
                            <span class="text-slate-500">{{ $event->starts_at->setTimezone(kParishTimezone())->format('j M') }}</span>
                        </a>
                    @endforeach
                </section>
            @endif
        </div>

        <aside class="space-y-5">
            @if ($society->meeting_schedule)
                <div class="rounded-2xl border border-slate-200 bg-white p-5 text-sm dark:border-white/10 dark:bg-slate-900">
                    <p class="font-heading font-bold text-ink dark:text-white">{{ __('Meetings') }}</p>
                    <p class="mt-1 text-slate-600 dark:text-slate-300">{{ $society->meeting_schedule }}</p>
                </div>
            @endif
            @if ($this->executives->isNotEmpty())
                <div class="rounded-2xl border border-slate-200 bg-white p-5 text-sm dark:border-white/10 dark:bg-slate-900">
                    <p class="font-heading font-bold text-ink dark:text-white">{{ __('Executives') }}</p>
                    <ul class="mt-2 space-y-1">
                        @foreach ($this->executives as $officer)
                            <li class="flex justify-between gap-3"><span>{{ $officer->user?->name }}</span><span class="text-slate-500">{{ $officer->officer_role->label() }}</span></li>
                        @endforeach
                    </ul>
                </div>
            @endif
            @if ($society->public_contact)
                <div class="rounded-2xl bg-lime-50 p-5 text-sm dark:bg-lime-500/10">
                    <p class="font-heading font-bold text-ink dark:text-white">{{ __('How to join') }}</p>
                    <p class="mt-1 whitespace-pre-line text-slate-700 dark:text-slate-200">{{ $society->public_contact }}</p>
                </div>
            @endif
        </aside>
    </div>
</div>
