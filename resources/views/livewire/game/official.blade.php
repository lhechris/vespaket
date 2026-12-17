<div class="max-h-[500px] space-y-4 overflow-y-auto">
    <x-cards-scroll :nextElementId="$nextElementId ?? ''">
        @forelse($gamesByDate as $date => $games)
        <section class="w-full rounded-xl bg-gray-900 p-4 text-white">
            <h2 class="mb-2 font-semibold text-yellow-400">
                {{ \Carbon\Carbon::parse($date)->translatedFormat('l d F Y') }}
            </h2>
            <div class="overflow-x-auto rounded-lg border border-gray-700">
                <table class="w-full table-fixed text-left text-sm">
                    <colgroup>
                        <col class="w-1/4">
                        <col class="w-1/5">
                        <col class="w-[55%]">
                    </colgroup>
                    <thead class="bg-black text-xs uppercase text-yellow-400">
                        <tr>
                            <th class="px-1 py-2"></th>
                            <th class="px-1 py-2">{{ __('vespaket.schedule') }}</th>
                            <th class="px-1 py-2">{{ __('vespaket.matchs') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-700">
                @foreach($games as $game)
                        <tr id="official-game-{{ $game['id'] }}">
                            <td class="px-1 py-2 text-center">
                                @foreach($game['officials'] as $member)
                                <div class="flex items-center gap-1">
                                    <span class="max-w-full min-w-8 break-words text-[10px] leading-tight ">{{ __('vespaket.'.$member['role']) }}</span>
                                    <div class="flex gap-0.5" role="group">
                                        <button type="button"
                                            wire:click="setAvailability({{ $member['id'] }}, {{ $game['id'] }}, 'yes')"
                                            aria-label="{{ $member['role'] }}: {{ __('vespaket.present') }}"
                                            aria-pressed="{{ $member['availability'] === 'yes' ? 'true' : 'false' }}"
                                            class="rounded px-1.5 py-1 text-xs {{ $member['availability'] === 'yes' ? 'bg-green-600 text-white' : 'bg-gray-800 text-gray-400 hover:bg-gray-700' }}">✓</button>
                                        <button type="button"
                                            wire:click="setAvailability({{ $member['id'] }}, {{ $game['id'] }}, 'no')"
                                            aria-label="{{ $member['role'] }}: {{ __('vespaket.absent') }}"
                                            aria-pressed="{{ $member['availability'] === 'no' ? 'true' : 'false' }}"
                                            class="rounded px-1.5 py-1 text-xs {{ $member['availability'] === 'no' ? 'bg-red-600 text-white' : 'bg-gray-800 text-gray-400 hover:bg-gray-700' }}">×</button>
                                    </div>
                                </div>
                                @endforeach
                            </td>

                            <td class="whitespace-nowrap px-1 py-2">
                                {{ \Carbon\Carbon::parse($game['date'])->translatedFormat('H:i') }}
                            </td>
                            <td class="break-words px-1 py-2">{{ $game['team_home'] }} - {{ $game['team_away'] }}</td>
                        </tr>
                @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        @empty
            <p class="text-gray-500">{{ __('vespaket.no_match') }}</p>
        @endforelse
    </x-cards-scroll>
</div>
