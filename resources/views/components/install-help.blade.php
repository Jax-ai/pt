{{-- How to add the app by hand, when the browser offers no one-tap install (shown by <x-install-app>). --}}
<div x-show="$store.pwa.help" x-cloak x-transition {{ $attributes->merge(['class' => 'mt-3 rounded-xl bg-sunken p-3.5 text-sm text-dim']) }}>
    <p class="font-semibold text-fg">Add it to your home screen</p>
    <p x-show="$store.pwa.samsung" class="mt-1">Tap the <b>menu (☰)</b> at the bottom → <b>Add page to</b> → <b>Home screen</b>.</p>
    <p x-show="$store.pwa.ios" class="mt-1">Tap <b>Share</b> → <b>Add to Home Screen</b>.</p>
    <p x-show="!$store.pwa.samsung && !$store.pwa.ios" class="mt-1">Open the browser menu <b>(⋮)</b> → <b>Install app</b> or <b>Add to home screen</b>.</p>
</div>
