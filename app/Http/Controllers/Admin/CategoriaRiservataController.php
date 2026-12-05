<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DocumentCategory;
use App\Models\Member;
use App\Support\AreaSoci;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Categorie dei documenti riservati (`document_categories` con scope `soci`). Una categoria decide chi vede i suoi
 * documenti: la «Senza categoria» di sistema è aperta a tutti i soci, le altre solo ai soci a cui sono assegnate
 * (qui, nella pagina della categoria, o dalla scheda del socio: stessa tabella). Permesso unico 'comunicazioni_soci'.
 */
class CategoriaRiservataController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeRiservati($request);
        AreaSoci::categoriaDocumenti(); // la categoria di sistema viene creata al primo uso se manca

        return view('admin.riservati.categorie.index', [
            'categories' => DocumentCategory::soci()->withCount(['documents', 'members'])
                ->orderByRaw('slug = ? desc', [DocumentCategory::SLUG_GENERALE])->orderBy('order')->orderBy('name')->get(),
        ]);
    }

    public function create(Request $request)
    {
        $this->authorizeRiservati($request);

        return view('admin.riservati.categorie.form', $this->formData(new DocumentCategory));
    }

    public function store(Request $request)
    {
        $this->authorizeRiservati($request);
        $data = $this->validated($request);

        $categoria = DocumentCategory::create($data + [
            'slug' => DocumentCategory::uniqueSlug(Str::slug($data['name']) ?: 'categoria'),
            'scope' => DocumentCategory::SCOPE_SOCI,
            'selectable' => true,
        ]);
        $this->syncSoci($categoria, $request);

        return redirect()->route('admin.categorie-riservate.index')->with('status', 'Categoria creata.');
    }

    public function edit(Request $request, DocumentCategory $categoria)
    {
        $this->authorizeCategoria($request, $categoria);

        return view('admin.riservati.categorie.form', $this->formData($categoria));
    }

    public function update(Request $request, DocumentCategory $categoria)
    {
        $this->authorizeCategoria($request, $categoria);
        $categoria->update($this->validated($request)); // lo slug non cambia: resta stabile per i riferimenti
        $this->syncSoci($categoria, $request);

        return redirect()->route('admin.categorie-riservate.index')->with('status', 'Categoria aggiornata.');
    }

    public function destroy(Request $request, DocumentCategory $categoria)
    {
        $this->authorizeCategoria($request, $categoria);

        $count = $categoria->documents()->count();
        abort_if($count > 0, 422, "Non puoi eliminare questa categoria: ha ancora {$count} documenti.");

        $categoria->delete(); // le assegnazioni ai soci cadono con la categoria (FK cascade)

        return redirect()->route('admin.categorie-riservate.index')->with('status', 'Categoria eliminata.');
    }

    private function formData(DocumentCategory $categoria): array
    {
        $assegnati = $categoria->exists ? $categoria->members()->pluck('members.id')->all() : [];

        return [
            'category' => $categoria,
            'assegnati' => $assegnati,
            // Assegnati in cima; dentro i due gruppi resta l'ordine alfabetico della query (l'ordinamento è stabile).
            'soci' => $this->sociElencati()->sortBy(fn (Member $m) => in_array($m->id, $assegnati, true) ? 0 : 1)->values(),
        ];
    }

    /** Soci che la pagina mostra e quindi può assegnare o togliere: quelli attivi. */
    private function sociElencati()
    {
        return Member::where('disabilitato', false)->orderBy('cognome')->orderBy('nome')
            ->get(['id', 'nome', 'cognome', 'codice_fiscale', 'ruolo']);
    }

    /**
     * Allinea le assegnazioni ai soci spuntati, ma solo tra quelli elencati: le assegnazioni dei soci disabilitati o rimossi
     * (non mostrati) restano com'erano, così tornano valide se il socio viene riattivato.
     */
    private function syncSoci(DocumentCategory $categoria, Request $request): void
    {
        $elencati = $this->sociElencati()->pluck('id');
        $scelti = collect($request->input('soci', []))->map(fn ($id) => (int) $id)->intersect($elencati);

        $categoria->members()->detach($elencati->diff($scelti)->values()->all());
        $categoria->members()->syncWithoutDetaching($scelti->values()->all());
    }

    /** Categoria riservata modificabile: scope `soci`, esclusa quella di sistema. */
    private function authorizeCategoria(Request $request, DocumentCategory $categoria): void
    {
        $this->authorizeRiservati($request);
        abort_unless($categoria->scope === DocumentCategory::SCOPE_SOCI && ! $categoria->isGenerale(), 404);
    }

    private function authorizeRiservati(Request $request): void
    {
        abort_unless($request->user('admin')->hasPermission('comunicazioni_soci'), 403);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:255'],
            'order' => ['nullable', 'integer', 'min:0'],
            'soci' => ['nullable', 'array'],
            'soci.*' => ['integer'],
        ]);
        unset($data['soci']);
        $data['order'] = (int) ($data['order'] ?? 0);

        return $data;
    }
}
