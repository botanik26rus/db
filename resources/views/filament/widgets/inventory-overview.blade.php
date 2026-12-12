<x-filament-widgets::widget>
    <div class="personal-overview">
        <section class="personal-welcome" aria-labelledby="personal-welcome-title">
            <div class="personal-welcome-content">
                <div class="personal-eyebrow">Личное пространство</div>
                <h2 id="personal-welcome-title">Добро пожаловать, {{ $ownerName }}!</h2>
                <p>Ваши цифровые данные, связи и доступы — в одном месте.</p>
            </div>
            <div class="personal-version">
                <x-filament::icon icon="heroicon-o-cube-transparent" class="personal-version-icon" />
                <span>Filament <strong>{{ $filamentVersion }}</strong></span>
            </div>
        </section>
        <div class="personal-overview-heading">
            <h2>Обзор данных</h2>
            <p>Количество записей в каждом разделе</p>
        </div>
        <div class="personal-stat-grid">
            @foreach ($cards as $key => $card)
                @if ($card['url'])
                    <a class="personal-stat personal-stat-link" href="{{ $card['url'] }}" wire:key="stat-{{ $key }}">
                @else
                    <div class="personal-stat" wire:key="stat-{{ $key }}">
                @endif
                    <div class="personal-stat-top">
                        <span class="personal-stat-icon"><x-filament::icon :icon="$card['icon']" /></span>
                        @if ($card['url'])
                            <x-filament::icon icon="heroicon-o-arrow-up-right" class="personal-stat-arrow" />
                        @endif
                    </div>
                    <div class="personal-stat-number">{{ number_format($card['count'], 0, ',', ' ') }}</div>
                    <div class="personal-stat-label">{{ $card['label'] }}</div>
                    <div class="personal-stat-scope">{{ $card['scope'] }}</div>
                @if ($card['url'])
                    </a>
                @else
                    </div>
                @endif
            @endforeach
        </div>
    </div>
</x-filament-widgets::widget>
