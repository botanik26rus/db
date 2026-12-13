<div class="personal-secret">
    <p class="personal-secret-note">Ключи видны на экране. Не передавайте их посторонним. Закройте окно после использования.</p>
    @foreach ($keys as $label => $secret)
        <div class="personal-secret" x-data="{ copied: false, manual: false }">
            <strong>{{ $label }}</strong>
            @if (filled($secret))
                <div class="personal-secret-value" x-ref="secret">{{ $secret }}</div>
                <div>
                    <x-filament::button type="button" color="gray" icon="heroicon-o-clipboard-document"
                        x-on:click="copied = false; manual = false; try { await navigator.clipboard.writeText($refs.secret.textContent); copied = true } catch (e) { const range = document.createRange(); range.selectNodeContents($refs.secret); const selection = window.getSelection(); if (selection) { selection.removeAllRanges(); selection.addRange(range) } manual = true }">
                        Скопировать
                    </x-filament::button>
                    <span x-show="copied" x-cloak role="status">Скопировано</span>
                    <p x-show="manual" x-cloak role="status" class="personal-secret-note">Копирование недоступно в браузере. Скопируйте выделенный ключ вручную.</p>
                </div>
            @else
                <p class="personal-secret-note">Не задан</p>
            @endif
        </div>
    @endforeach
</div>
