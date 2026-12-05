@extends('adminlte::page')

@php $editing = $category->exists; @endphp

@section('title', $editing ? 'Modifica categoria riservata' : 'Nuova categoria riservata')

@section('content_header')
    <h1>{{ $editing ? 'Modifica categoria riservata' : 'Nuova categoria riservata' }}</h1>
@stop

@section('content')
    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ $editing ? route('admin.categorie-riservate.update', $category) : route('admin.categorie-riservate.store') }}">
        @csrf
        @if ($editing) @method('PUT') @endif

        <div class="card">
            <div class="card-body">
                <div class="form-row">
                    <div class="form-group col-md-8">
                        <label>Nome</label>
                        <input name="name" value="{{ old('name', $category->name) }}" class="form-control" required>
                    </div>
                    <div class="form-group col-md-4">
                        <label>Ordine</label>
                        <input name="order" type="number" min="0" value="{{ old('order', $category->order ?? 0) }}" class="form-control">
                    </div>
                </div>
                <div class="form-group mb-0">
                    <label>Descrizione <small class="text-muted">(opzionale, solo per te)</small></label>
                    <textarea name="description" class="form-control" rows="2">{{ old('description', $category->description) }}</textarea>
                </div>
            </div>
        </div>

        @php($spuntati = array_map('intval', session()->hasOldInput() ? (array) old('soci', []) : $assegnati))
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Soci che vedono questa categoria
                    <span class="badge badge-primary ml-1" id="soci-conteggio">{{ count($spuntati) }}</span>
                </h3>
            </div>
            <div class="card-body">
                @if ($soci->isEmpty())
                    <p class="text-muted mb-0">Nessun socio attivo in <a href="{{ route('admin.membri.index') }}">Membri</a>.</p>
                @else
                    <input type="search" id="soci-ricerca" class="form-control mb-2" placeholder="Cerca per nome, cognome o codice fiscale">
                    <div class="border rounded" style="max-height:24rem; overflow-y:auto">
                        <table class="table table-sm table-hover mb-0">
                            <tbody>
                                @foreach ($soci as $socio)
                                    <tr data-cerca="{{ mb_strtolower($socio->cognome.' '.$socio->nome.' '.$socio->cognome.' '.$socio->codice_fiscale) }}">
                                        <td style="width:1%">
                                            <input type="checkbox" name="soci[]" value="{{ $socio->id }}" id="socio-{{ $socio->id }}" class="socio-spunta"
                                                   @checked(in_array($socio->id, $spuntati, true))>
                                        </td>
                                        <td><label for="socio-{{ $socio->id }}" class="mb-0 font-weight-normal">{{ $socio->cognome }} {{ $socio->nome }}</label></td>
                                        <td class="text-muted small">{{ \App\Models\Member::RUOLI[$socio->ruolo] ?? $socio->ruolo }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                <small class="text-muted d-block mt-2">
                    Gli assegnati sono in cima. Le stesse spunte si trovano anche nella scheda di ciascun socio, in Membri. I soci
                    disabilitati o rimossi non compaiono e la loro assegnazione resta com'è.
                </small>
            </div>

            <div class="card-footer">
                <button type="submit" class="btn btn-primary">{{ $editing ? 'Salva' : 'Crea categoria' }}</button>
                <a href="{{ route('admin.categorie-riservate.index') }}" class="btn btn-link">Annulla</a>
            </div>
        </div>
    </form>
@stop

@section('js')
    <script>
        // Ricerca nell'elenco dei soci (nasconde le righe, le spunte nascoste restano inviate) e conteggio degli spuntati.
        (function () {
            const ricerca = document.getElementById('soci-ricerca');
            const conteggio = document.getElementById('soci-conteggio');
            const spunte = document.querySelectorAll('.socio-spunta');
            if (ricerca) {
                ricerca.addEventListener('keydown', function (e) {
                    if (e.key === 'Enter') e.preventDefault(); // Invio nella ricerca non deve salvare il modulo
                });
                ricerca.addEventListener('input', function () {
                    const testo = ricerca.value.trim().toLowerCase();
                    document.querySelectorAll('tr[data-cerca]').forEach(function (riga) {
                        riga.style.display = riga.dataset.cerca.includes(testo) ? '' : 'none';
                    });
                });
            }
            spunte.forEach(function (spunta) {
                spunta.addEventListener('change', function () {
                    conteggio.textContent = document.querySelectorAll('.socio-spunta:checked').length;
                });
            });
        })();
    </script>
@stop
