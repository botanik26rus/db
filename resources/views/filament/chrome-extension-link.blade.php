@php
    $version = app(\App\Services\Browser\ChromeExtension::class)->version();
@endphp
@if ($version !== null)
    <a class="fi-sidebar-item-btn personal-chrome-download" href="{{ route('chrome-extension.download', ['version' => $version]) }}"
       download title="Скачать расширение Chrome {{ $version }}" aria-label="Скачать расширение Chrome {{ $version }}">
        <x-filament::icon icon="heroicon-o-arrow-down-tray" class="fi-icon fi-size-md" />
        <span class="personal-chrome-download-label">
            Расширение Chrome <small>v{{ $version }}</small>
        </span>
    </a>
@endif
