<div>
    <x-shell :heading="__('app.notifications.title')" :sub="__('app.notifications.sub')">
        <style>
            .notif-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 14px; flex-wrap: wrap; }
            .notif-count { font-size: 13px; color: #6c6a70; }
            .notif-list { display: flex; flex-direction: column; gap: 10px; }
            .notif-row { background: #fff; border-radius: 14px; padding: 14px 16px; box-shadow: 0 1px 3px rgba(20,16,14,.06);
                         display: flex; gap: 12px; align-items: flex-start; }
            .notif-row.is-unread { border-inline-start: 3px solid var(--brand); }
            .notif-dot { width: 8px; height: 8px; border-radius: 50%; background: var(--brand); margin-top: 7px; flex: 0 0 auto; }
            .notif-main { flex: 1; min-width: 0; }
            .notif-title { font-weight: 600; font-size: 15px; }
            .notif-body { color: #6c6a70; font-size: 13.5px; margin-top: 4px; word-break: break-word; }
            .notif-time { color: #9a9590; font-size: 12px; margin-top: 6px; }
            .notif-actions { display: flex; gap: 8px; }
            @media (max-width: 700px) {
                .notif-row { padding: 12px; }
                .notif-title { font-size: 14px; }
            }
        </style>

        <div class="notif-head">
            <span class="notif-count">{{ __('app.notifications.unread_count', ['count' => \App\Support\Display::number($unread)]) }}</span>
            <span class="notif-actions">
                @if ($canBroadcast)
                    <a class="btn btn-secondary btn-sm" href="{{ route('notifications.compose') }}">{{ __('app.notifications.compose') }}</a>
                @endif
                @if ($unread > 0)
                    <button type="button" class="btn btn-ghost btn-sm" wire:click="markAllRead" data-guard wire:target="markAllRead">
                        {{ __('app.notifications.mark_all') }}
                    </button>
                @endif
            </span>
        </div>

        @if ($items === [])
            <x-ui.empty icon="○" :title="__('app.notifications.empty_title')" :text="__('app.notifications.empty_body')" />
        @else
            <div class="notif-list">
                @foreach ($items as $item)
                    <div class="notif-row {{ $item['unread'] ? 'is-unread' : '' }}" wire:key="notif-{{ $item['id'] }}">
                        <span class="notif-dot" style="{{ $item['unread'] ? '' : 'background:transparent' }}"></span>
                        <div class="notif-main">
                            <div class="notif-title">{{ $item['title'] }}</div>
                            <div class="notif-body">{{ $item['body'] }}</div>
                            <div class="notif-time">{{ \App\Support\Display::dateTime($item['at']) }}</div>
                        </div>
                        <div class="notif-actions">
                            @if ($item['unread'])
                                <button type="button" class="btn btn-ghost btn-sm" wire:click="open('{{ $item['id'] }}')" data-guard wire:target="open">
                                    {{ __('app.notifications.mark_read') }}
                                </button>
                            @endif
                            @if ($item['link'] !== null)
                                <a class="btn btn-secondary btn-sm" href="{{ $item['link'] }}">{{ __('app.notifications.open') }}</a>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            <div style="margin-top:14px;text-align:center;">
                <button type="button" class="btn btn-ghost btn-sm" wire:click="loadMore" data-guard wire:target="loadMore">
                    {{ __('app.notifications.load_more') }}
                </button>
            </div>
        @endif
    </x-shell>
</div>
