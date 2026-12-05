@extends('layouts.public')

@section('title', 'Documenti per tutti i soci — '.config('app.public_name'))

@section('noindex', '1')

@section('content')
    <div class="max-w-4xl mx-auto px-4 py-10">
        <x-soci-breadcrumb :items="[['Documenti', route('soci.documenti')], ['Per tutti i soci']]" />
        <h1 class="text-2xl font-bold text-gray-900 mb-1">Documenti per tutti i soci</h1>
        <div class="w-14 h-1 bg-[#cc0000] mb-6"></div>

        @if ($sottocategorie->isNotEmpty())
            <form method="GET" class="mb-4 flex flex-wrap items-center gap-2">
                <label for="sottocategoria" class="text-sm text-gray-600">Sottocategoria</label>
                <select id="sottocategoria" name="sottocategoria" onchange="this.form.submit()"
                        class="rounded border border-gray-300 px-3 py-1.5 text-sm">
                    <option value="">Tutte</option>
                    @foreach ($sottocategorie as $voce)
                        <option value="{{ $voce }}" @selected($voce === $sottocategoria)>{{ $voce }}</option>
                    @endforeach
                </select>
                <noscript><button type="submit" class="rounded border border-gray-300 px-3 py-1.5 text-sm">Filtra</button></noscript>
            </form>
        @endif

        @if ($documenti->isEmpty())
            <p class="text-gray-500">Nessun documento.</p>
        @else
            <div class="rounded-lg border border-gray-200 bg-white overflow-hidden">
                @include('soci.documenti._elenco', ['documenti' => $documenti, 'storico' => true])
            </div>
            <div class="mt-6">{{ $documenti->links() }}</div>
        @endif
    </div>
@endsection
