<?php

namespace App\Http\Controllers\Soci;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\DocumentCategory;
use App\Models\DocumentoAccesso;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Documenti riservati per i soci loggati (route dietro auth:member + area.soci, vedi routes/soci.php).
 * Un socio vede i documenti «Senza categoria» (per tutti i soci, in ordine di pubblicazione) e quelli delle categorie
 * che gli sono state assegnate. Il file si apre sempre prima in anteprima, se il formato ne ha una; il download parte
 * solo dal pulsante esplicito, ed entrambi finiscono nel registro.
 */
class DocumentiController extends Controller
{
    /** Documenti per tutti i soci mostrati nella pagina principale; gli altri in «Vedi tutti». */
    public const GENERALI_IN_PAGINA = 20;

    public function index(Request $request)
    {
        $member = $request->user('member');

        $generali = Document::generali()->published()->orderByDesc('published_at')->orderByDesc('id');

        $categorie = $member->categorieRiservate()
            ->where('slug', '!=', DocumentCategory::SLUG_GENERALE)
            ->with(['documents' => fn ($q) => $q->published()->orderBy('title')])
            ->orderBy('order')->orderBy('name')
            ->get()
            ->filter(fn (DocumentCategory $c) => $c->documents->isNotEmpty());

        return view('soci.documenti.index', [
            'generali' => (clone $generali)->limit(self::GENERALI_IN_PAGINA)->get(),
            'totaleGenerali' => $generali->count(),
            'categorie' => $categorie,
        ]);
    }

    /** Storico completo dei documenti per tutti i soci, filtrabile per sottocategoria. */
    public function generali(Request $request)
    {
        $sottocategoria = (string) $request->input('sottocategoria');

        $documenti = Document::generali()->published()
            ->when($sottocategoria !== '', fn ($q) => $q->where('sottocategoria', $sottocategoria))
            ->orderByDesc('published_at')->orderByDesc('id')
            ->paginate(30)->withQueryString();

        return view('soci.documenti.generali', [
            'documenti' => $documenti,
            'sottocategoria' => $sottocategoria,
            'sottocategorie' => Document::generali()->published()->whereNotNull('sottocategoria')
                ->distinct()->orderBy('sottocategoria')->pluck('sottocategoria'),
        ]);
    }

    public function anteprima(Request $request, Document $document)
    {
        $member = $this->autorizza($request, $document);
        DocumentoAccesso::record($document, $member, DocumentoAccesso::ANTEPRIMA, $request);

        return view('soci.documenti.anteprima', ['document' => $document]);
    }

    /**
     * File mostrato dall'anteprima (iframe/img), inline e non registrato: il file stesso per PDF e immagini, il PDF di
     * anteprima per gli altri formati (404 se manca).
     */
    public function file(Request $request, Document $document)
    {
        $this->autorizza($request, $document);

        if ($document->anteprimaDiretta()) {
            return $this->risposta($document, $document->file_path, $document->download_name, 'inline');
        }

        return $this->risposta($document, $document->preview_path, Str::beforeLast($document->download_name, '.').'.pdf', 'inline');
    }

    public function scarica(Request $request, Document $document)
    {
        $member = $this->autorizza($request, $document);
        DocumentoAccesso::record($document, $member, DocumentoAccesso::DOWNLOAD, $request);

        return $this->risposta($document, $document->file_path, $document->download_name, 'attachment');
    }

    private function autorizza(Request $request, Document $document)
    {
        $member = $request->user('member');
        abort_unless($member->puoVedere($document->loadMissing('category')), 404);

        return $member;
    }

    private function risposta(Document $document, ?string $path, string $nome, string $disposition)
    {
        $disk = Storage::disk($document->disk());
        abort_unless($path && $disk->exists($path), 404);

        return $disk->response($path, $nome, [], $disposition);
    }
}
