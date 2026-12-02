<div class="text-center">
    <h1 class="text-2xl font-semibold text-gray-900">Découvrir Vespaket</h1>
    <p class="mt-3 text-sm text-gray-600">
        Choisissez une équipe disponible pour créer votre accès coach à la démonstration.
    </p>

    <form class="mt-6" wire:submit="enter">
        <label for="teamId" class="block text-left text-sm font-medium text-gray-700">
            Équipe
        </label>
        <select
            id="teamId"
            wire:model="teamId"
            required
            class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
        >
            <option value="">Choisissez une équipe</option>
            @foreach($teams as $team)
                <option value="{{ $team->id }}">{{ $team->name }}</option>
            @endforeach
        </select>

        @error('teamId')
            <p class="mt-2 text-left text-sm text-red-600" role="alert">{{ $message }}</p>
        @enderror

        @if($teams->isEmpty())
            <p class="mt-3 text-left text-sm text-gray-600">
                Aucune équipe n’est disponible pour le moment.
            </p>
        @endif

        <x-primary-button class="mt-6" :disabled="$teams->isEmpty()">
            Créer mon accès coach
        </x-primary-button>
    </form>
</div>
