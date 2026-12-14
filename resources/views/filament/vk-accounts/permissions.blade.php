<div class="space-y-3 text-sm">
    <p>Права приложения по ответу VK API. Даже выданное разрешение не гарантирует доступ к каждому методу.</p>
    @if($entry->permissions_mask === null)
        <p>Права не подтверждены. {{ $entry->permissions_error ? \App\Services\Vk\VkFriendRequests::reasonLabel($entry->permissions_error) : 'Сначала нажмите «Проверить права».' }}</p>
    @else
        <p>Маска: {{ $entry->permissions_mask }}. Проверено: {{ $entry->permissions_checked_at?->timezone(config('app.display_timezone'))->format('d.m.Y H:i') ?? '—' }}.</p>
    @endif
    <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
        @foreach($bits as $bit => $scope)
            <div class="flex items-center gap-2">
                @if($entry->permissions_mask === null)
                    <span class="text-gray-500" title="Не подтверждено">?</span>
                @elseif(($entry->permissions_mask & $bit) === $bit)
                    <span class="text-green-600" title="Выдано">✓</span>
                @else
                    <span class="text-red-600" title="Не указано в маске">✕</span>
                @endif
                <span>{{ $labels[$scope] ?? $scope }} <small class="text-gray-500">({{ $scope }})</small></span>
            </div>
        @endforeach
    </div>
    <p>Выданные при авторизации scope: {{ $entry->granted_scope ?? 'ВК не сообщил' }}.</p>
    <p>Запрошенные scope: {{ $entry->requested_scope ?? 'Не сохранены' }}.</p>
</div>
