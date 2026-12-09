@php
    $flash = collect(['success', 'error', 'warning', 'info'])
        ->mapWithKeys(fn ($type) => [$type => session($type)])
        ->filter();
@endphp

<div id="toast-stack" class="pointer-events-none fixed inset-x-4 top-20 z-[80] flex flex-col items-end gap-2 sm:left-auto sm:right-6 sm:w-[380px]">
    @foreach ($flash as $type => $message)
        @php
            $styles = [
                'success' => 'border-white/[0.12] bg-ink-850 text-slate-200',
                'error' => 'border-rose-400/25 bg-ink-850 text-rose-200',
                'warning' => 'border-amber-400/25 bg-ink-850 text-amber-200',
                'info' => 'border-sky-400/25 bg-ink-850 text-sky-200',
            ][$type];
            $icon = ['success' => 'check-circle-2', 'error' => 'x-circle', 'warning' => 'triangle-alert', 'info' => 'info'][$type];
        @endphp
        <div
            x-data="{ show: true }"
            x-init="setTimeout(() => show = false, 6000)"
            x-show="show"
            x-transition:leave="transition ease-in duration-200"
            x-transition:leave-start="opacity-100 translate-y-0"
            x-transition:leave-end="opacity-0 -translate-y-2"
            class="pointer-events-auto flex w-full items-start gap-3 rounded-xl border px-4 py-3 text-sm shadow-2xl backdrop-blur-md animate-rise {{ $styles }}"
        >
            <i data-lucide="{{ $icon }}" class="mt-0.5 h-4 w-4 shrink-0"></i>
            <p class="pr-2 leading-relaxed">{{ $message }}</p>
            <button type="button" @click="show = false" class="ml-auto text-current/60 hover:text-current" aria-label="Dismiss">
                <i data-lucide="x" class="h-4 w-4"></i>
            </button>
        </div>
    @endforeach
</div>
