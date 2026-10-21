<x-layouts.base class="min-h-screen" light>
    <div class="flex min-h-screen flex-col">
        <x-site.header />

        <main class="flex-1">
            {{ $slot }}
        </main>

        <x-site.footer />
    </div>
</x-layouts.base>
