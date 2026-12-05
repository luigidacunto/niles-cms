@extends('layouts.public')

@section('title', $document->title.' — '.config('app.public_name'))

@section('noindex', '1')

@section('content')
    <div class="max-w-5xl mx-auto px-4 py-10">
        <x-soci-breadcrumb :items="array_filter([
            ['Documenti', route('soci.documenti')],
            $document->category->isGenerale() ? ['Per tutti i soci', route('soci.documenti.generali')] : [$document->category->label()],
            $document->sottocategoria ? [$document->sottocategoria] : null,
        ])" />

        <div class="flex flex-wrap items-start justify-between gap-4 mb-4">
            <div>
                <h1 class="text-2xl font-semibold text-gray-900">{{ $document->title }}</h1>
                @if ($document->description)
                    <p class="text-gray-600 mt-1">{{ $document->description }}</p>
                @endif
            </div>
            {{-- Il download è sempre una scelta esplicita: aprire il documento mostra solo l'anteprima. --}}
            <a href="{{ route('soci.documenti.scarica', $document) }}"
               class="inline-flex items-center gap-2 rounded border border-gray-300 px-4 py-2 text-sm text-gray-700 hover:border-[#cc0000] hover:text-[#cc0000] transition-colors">
                <i class="fas fa-download"></i> Scarica {{ strtoupper($document->extension) }}{{ $document->human_size ? ' ('.$document->human_size.')' : '' }}
            </a>
        </div>

        @if ($document->isImmagine())
            <img src="{{ route('soci.documenti.file', $document) }}" alt="{{ $document->title }}" class="max-w-full mx-auto rounded border border-gray-200">
        @elseif ($document->haAnteprima())
            @unless ($document->anteprimaDiretta())
                <p class="mb-2 text-sm text-gray-500">Anteprima in PDF; «Scarica» salva il file originale ({{ strtoupper($document->extension) }}).</p>
            @endunless
            <iframe src="{{ route('soci.documenti.file', $document) }}" title="{{ $document->title }}"
                    class="w-full rounded border border-gray-200" style="height:80vh"></iframe>
        @else
            <div class="rounded-lg border border-gray-200 bg-gray-50 px-6 py-10 text-center text-gray-600">
                <i class="fas {{ $document->fa_icon }} {{ $document->icon_color_class }} mb-3" style="font-size:3rem"></i>
                <p>Anteprima non disponibile per questo formato ({{ strtoupper($document->extension) }}): usa «Scarica» per aprirlo.</p>
            </div>
        @endif
    </div>
@endsection
