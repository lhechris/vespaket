<div class="max-w-xl mx-auto space-y-6">

    <h1 class="text-2xl font-bold text-gray-900">
        {{ __('vespaket.new_match', ['team' => $team->name]) }}
    </h1>

    <form wire:submit="save" class="bg-white p-4 rounded-xl shadow space-y-3">

        <div>
            <x-input-label for="team_home" :value="__('vespaket.team_home')" />
            <x-text-input wire:model="team_home" id="team_home" name="team_home" type="text" class="mt-1 block w-full" required autofocus autocomplete="Locaux" />
            <x-input-error class="mt-2" :messages="$errors->get('team_home')" />
        </div>
        <div>
            <x-input-label for="team_away" :value="__('vespaket.team_away')" />
            <x-text-input wire:model="team_away" id="team_away" name="team_away" type="text" class="mt-1 block w-full" required autofocus autocomplete="Visiteurs" />
            <x-input-error class="mt-2" :messages="$errors->get('team_away')" />
        </div>


        <div>
            <x-input-label for="date" :value="__('vespaket.match_date')" />
            <x-text-input wire:model="date" id="date" name="date" type="datetime-local" class="mt-1 block w-full" required autofocus autocomplete="date" />
            <x-input-error class="mt-2" :messages="$errors->get('date')" />
        </div>

        <div>
            <x-input-label for="numero" :value="__('vespaket.match_number')" />
            <x-text-input wire:model="numero" id="numero" name="numero" type="text" class="mt-1 block w-full" autofocus autocomplete="numero" />
            <x-input-error class="mt-2" :messages="$errors->get('numero')" />
        </div>

        <div>
            <x-input-label for="place_id" :value="__('vespaket.location')" />
            <select wire:model="place_id" class="w-full rounded border border-gray-300 px-3 py-2 text-black">
                <option value="">-- {{ __('vespaket.select_sport_hall') }} --</option>
                @foreach($places as $place)
                    <option value="{{ $place->id }}">{{ $place->city }}, {{ $place->libelle }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <x-input-label for="rendezvous" :value="__('vespaket.meet')" />
            <x-text-input wire:model="rendezvous" id="rendezvous" name="rendezvous" type="text" class="mt-1 block w-full" required autofocus autocomplete="rendezvous" />
            <x-input-error class="mt-2" :messages="$errors->get('rendezvous')" />
        </div>

        <div>
            <x-input-label for="score" :value="__('vespaket.score_home')" />
            <x-text-input wire:model="score_home" id="score_home" name="score_home" type="text" class="mt-1 block w-full" autofocus autocomplete="score" />
            <x-input-error class="mt-2" :messages="$errors->get('score_home')" />
        </div>
        <div>
            <x-input-label for="score" :value="__('vespaket.score_away')" />
            <x-text-input wire:model="score_away" id="score_home" name="score_away" type="text" class="mt-1 block w-full" autofocus autocomplete="score" />
            <x-input-error class="mt-2" :messages="$errors->get('score_away')" />
        </div>

        <div>
            <x-input-label for="commentaire" :value="__('vespaket.match_comments')" />
            <x-text-input wire:model="commentaire" id="commentaire" name="commentaire" type="text" class="mt-1 block w-full" autofocus autocomplete="commentaire" />
            <x-input-error class="mt-2" :messages="$errors->get('commentaire')" />
        </div>

        <x-primary-button >
            {{ __('actions.add') }}
        </x-primary-button>

    </form>

</div>