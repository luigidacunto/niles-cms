<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\CommitteeInfo;
use App\Models\Corso;
use App\Models\DatiFatturazioneCorso;
use App\Models\IscrizioneCorso;
use App\Models\Persona;
use App\Models\TipologiaCorso;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Elenco iscritti di un corso: ritiro/ripristino senza cancellare, filtro, export per stato, elenco da stampare, pillola presenza. */
class IscrittiRitiroStampaTest extends TestCase
{
    use RefreshDatabase;

    private Corso $corso;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = Admin::create(['name' => 'A', 'email' => 'a@example.test', 'password' => 'x', 'role' => 'admin', 'active' => true]);
        $this->corso = Corso::create([
            'tipologia_corso_id' => TipologiaCorso::create(['nome' => 'Corso BLSD', 'sigla' => 'BLSD'])->id, 'slug' => 'b1', 'protocollo' => 'B1',
            'admin_id' => $this->admin->id, 'costo' => 35, 'pubblicato' => true,
            'data_inizio' => now()->addDays(5), 'data_fine' => now()->addDays(5)->addHours(4),
        ]);
    }

    private function iscrivi(string $cf, string $nome, string $cognome, string $metodo = 'Bonifico', ?DatiFatturazioneCorso $fatt = null, ?Corso $corso = null): IscrizioneCorso
    {
        $persona = Persona::daDati(['nome' => $nome, 'cognome' => $cognome, 'codice_fiscale' => $cf, 'email' => strtolower($nome).'@example.test']);

        return IscrizioneCorso::create([
            'corso_id' => ($corso ?? $this->corso)->id,
            'dati_fatturazione_corso_id' => ($fatt ?? DatiFatturazioneCorso::create(['tipo' => 'privato', 'nome' => $nome, 'cognome' => $cognome, 'metodo_pagamento' => $metodo]))->id,
            'persona_id' => $persona->id, 'nome' => $nome, 'cognome' => $cognome, 'email' => $persona->email, 'telefono' => '333',
            'codice_fiscale' => $cf, 'privacy_accettata_at' => now(),
        ]);
    }

    public function test_ritira_e_ripristina_senza_cancellare_con_filtro_di_elenco(): void
    {
        $mario = $this->iscrivi('RSSMRA80A01H501U', 'Mario', 'Rossi');
        $anna = $this->iscrivi('VRDNNA85M41F205Z', 'Anna', 'Verdi');
        $a = $this->actingAs($this->admin, 'admin');

        $a->put(route('admin.corsi.iscritti.ritira', [$this->corso, $mario]), ['nota' => 'Non può più venire'])->assertRedirect();

        $mario->refresh();
        $this->assertTrue($mario->ritirata());
        $this->assertSame('Non può più venire', $mario->nota_ritiro);
        $this->assertSame(2, IscrizioneCorso::count());                                  // non cancellato

        // (L'avviso di conferma contiene il nome: per riconoscere le righe si usano le email.)
        $a->get(route('admin.corsi.iscritti.index', $this->corso))->assertSee('è stato ritirato dal corso')->assertSee('anna@example.test')->assertDontSee('mario@example.test')
            ->assertSee('Attivi (1)')->assertSee('Ritirati (1)');
        $a->get(route('admin.corsi.iscritti.index', [$this->corso, 'stato' => 'ritirati']))->assertSee('mario@example.test')->assertDontSee('anna@example.test')->assertSee('Non può più venire');
        $a->get(route('admin.corsi.iscritti.index', [$this->corso, 'stato' => 'tutti']))->assertSee('mario@example.test')->assertSee('anna@example.test');

        $a->put(route('admin.corsi.iscritti.ripristina', [$this->corso, $mario]))->assertRedirect();
        $this->assertFalse($mario->fresh()->ritirata());
        $this->assertNull($mario->fresh()->nota_ritiro);
    }

    public function test_corso_con_soli_ritirati_si_elimina_e_libera_la_persona(): void
    {
        $mario = $this->iscrivi('RSSMRA80A01H501U', 'Mario', 'Rossi');
        $a = $this->actingAs($this->admin, 'admin');

        // Attivo: bloccato, con messaggio leggibile (non un 422 grezzo).
        $a->delete(route('admin.corsi.destroy', $this->corso))->assertRedirect(route('admin.corsi.index'))->assertSessionHasErrors('elimina');
        $this->assertNotNull(Corso::find($this->corso->id));

        $mario->update(['ritirata_at' => now()]);
        $a->delete(route('admin.corsi.destroy', $this->corso))->assertSessionHas('status');
        $this->assertSame(0, Corso::count() + IscrizioneCorso::count() + DatiFatturazioneCorso::count());
        $this->assertTrue(Persona::find($mario->persona_id)->eliminabile());
    }

    public function test_corso_con_ritirati_ma_incasso_registrato_non_si_elimina(): void
    {
        $fatt = DatiFatturazioneCorso::create(['tipo' => 'privato', 'nome' => 'Mario', 'cognome' => 'Rossi', 'metodo_pagamento' => 'Bonifico', 'incassato_importo' => 35, 'incassato_at' => now()]);
        $this->iscrivi('RSSMRA80A01H501U', 'Mario', 'Rossi', 'Bonifico', $fatt)->update(['ritirata_at' => now()]);

        $this->actingAs($this->admin, 'admin')->delete(route('admin.corsi.destroy', $this->corso))->assertSessionHasErrors('elimina');
        $this->assertSame(1, IscrizioneCorso::count());
    }

    public function test_permessi_e_iscrizione_di_un_altro_corso(): void
    {
        $mario = $this->iscrivi('RSSMRA80A01H501U', 'Mario', 'Rossi');
        $altro = Corso::create(['tipologia_corso_id' => $this->corso->tipologia_corso_id, 'slug' => 'b2', 'protocollo' => 'B2', 'admin_id' => $this->admin->id,
            'costo' => 0, 'pubblicato' => true, 'data_inizio' => now()->addDays(9), 'data_fine' => now()->addDays(9)->addHours(4)]);
        $lettore = Admin::create(['name' => 'L', 'email' => 'l@example.test', 'password' => 'x', 'role' => 'editor', 'active' => true, 'permissions' => ['corsi' => ['read']]]);

        $this->actingAs($lettore, 'admin')->put(route('admin.corsi.iscritti.ritira', [$this->corso, $mario]))->assertForbidden();
        $this->actingAs($lettore, 'admin')->get(route('admin.corsi.iscritti.index', $this->corso))->assertOk()->assertDontSee('Ritira dal corso');
        $this->actingAs($this->admin, 'admin')->put(route('admin.corsi.iscritti.ritira', [$altro, $mario]))->assertNotFound();   // non è di quel corso
        $this->assertFalse($mario->fresh()->ritirata());
    }

    public function test_chi_si_e_ritirato_puo_iscriversi_di_nuovo_e_il_ripristino_non_crea_doppioni(): void
    {
        Mail::fake();
        $mario = $this->iscrivi('RSSMRA80A01H501U', 'Mario', 'Rossi');
        $a = $this->actingAs($this->admin, 'admin');
        $a->put(route('admin.corsi.iscritti.ritira', [$this->corso, $mario]));

        // Reinserito a mano: ora non è un doppione perché la precedente iscrizione è ritirata.
        $a->post(route('admin.corsi.iscritti.store', $this->corso), [
            'nominativo' => ['nome' => 'Mario', 'cognome' => 'Rossi', 'email' => 'mario@example.test', 'telefono' => '333', 'codice_fiscale' => 'RSSMRA80A01H501U',
                'via' => 'Via Roma 1', 'comune' => 'Bologna', 'provincia' => 'BO', 'cap' => '40100'],
            'fatturazione_modo' => 'stessi', 'fatturazione' => ['metodo_pagamento' => 'Contanti'], 'privacy_confermata' => 1,
        ])->assertRedirect();
        $this->assertSame(2, IscrizioneCorso::count());

        // Ripristinare la vecchia ora creerebbe un secondo iscritto attivo: negato.
        $a->put(route('admin.corsi.iscritti.ripristina', [$this->corso, $mario]))->assertSessionHasErrors('ripristina');
        $this->assertTrue($mario->fresh()->ritirata());
    }

    public function test_il_clic_della_persona_sul_link_non_compare_nel_pannello(): void
    {
        $mario = $this->iscrivi('RSSMRA80A01H501U', 'Mario', 'Rossi');
        $mario->update(['presenza_confermata_at' => now()]);

        $this->actingAs($this->admin, 'admin')->get(route('admin.corsi.iscritti.index', $this->corso))
            ->assertDontSee('Confermata')->assertSee('Segna presente');
    }

    public function test_segna_e_annulla_la_presenza_con_filtri_ed_export(): void
    {
        $mario = $this->iscrivi('RSSMRA80A01H501U', 'Mario', 'Rossi');
        $this->iscrivi('VRDNNA85M41F205Z', 'Anna', 'Verdi');
        $a = $this->actingAs($this->admin, 'admin');
        $url = route('admin.corsi.iscritti.presenza', [$this->corso, $mario]);

        $a->put($url, ['presente' => 1])->assertSessionHas('status');
        $this->assertNotNull($mario->fresh()->presente_at);
        $this->assertNull($mario->fresh()->presenza_confermata_at);                       // campo del clic della persona: intatto

        $primo = $mario->fresh()->presente_at;
        $a->put($url, ['presente' => 1]);                                                  // doppio clic: stato voluto, nessuna inversione
        $this->assertEquals($primo, $mario->fresh()->presente_at);

        $a->get(route('admin.corsi.iscritti.index', [$this->corso, 'stato' => 'presenti']))->assertSee('Rossi')->assertDontSee('Verdi');
        $a->get(route('admin.corsi.iscritti.index', [$this->corso, 'stato' => 'assenti']))->assertSee('Verdi')->assertDontSee('Rossi');
        $risposta = $a->get(route('admin.corsi.iscritti.export', [$this->corso, 'csv']));
        $this->assertStringStartsWith('text/csv', $risposta->headers->get('Content-Type'));
        $csv = $risposta->streamedContent();
        $this->assertStringContainsString('Presente,"Presenza segnata il"', $csv);
        $this->assertMatchesRegularExpression('/Mario.*,Sì,/', $csv);

        $a->put($url, ['presente' => 0]);                                                  // clic errato annullato
        $this->assertNull($mario->fresh()->presente_at);
        $this->assertSame(2, $this->corso->iscrizioni()->assenti()->count());
    }

    public function test_presenza_negata_a_ritirati_corsi_annullati_e_a_chi_non_scrive(): void
    {
        $mario = $this->iscrivi('RSSMRA80A01H501U', 'Mario', 'Rossi');
        $anna = $this->iscrivi('VRDNNA85M41F205Z', 'Anna', 'Verdi');
        $a = $this->actingAs($this->admin, 'admin');

        $mario->update(['ritirata_at' => now()]);
        $a->put(route('admin.corsi.iscritti.presenza', [$this->corso, $mario]), ['presente' => 1])->assertSessionHasErrors('presenza');
        $this->assertNull($mario->fresh()->presente_at);

        $altro = Corso::create([
            'tipologia_corso_id' => $this->corso->tipologia_corso_id, 'slug' => 'b2', 'protocollo' => 'B2', 'admin_id' => $this->admin->id,
            'costo' => 0, 'pubblicato' => true, 'data_inizio' => now()->addDays(9), 'data_fine' => now()->addDays(9)->addHours(4),
        ]);
        $a->put(route('admin.corsi.iscritti.presenza', [$altro, $anna]), ['presente' => 1])->assertNotFound();   // iscritto di un altro corso

        $this->corso->forceFill(['annullato_at' => now()])->save();
        $a->put(route('admin.corsi.iscritti.presenza', [$this->corso, $anna]), ['presente' => 1])->assertSessionHasErrors('presenza');
        $this->assertNull($anna->fresh()->presente_at);

        $this->corso->forceFill(['annullato_at' => null])->save();
        $lettore = Admin::create(['name' => 'L', 'email' => 'l@example.test', 'password' => 'x', 'role' => 'editor', 'active' => true, 'permissions' => ['corsi' => ['read']]]);
        $this->actingAs($lettore, 'admin')->put(route('admin.corsi.iscritti.presenza', [$this->corso, $anna]), ['presente' => 1])->assertForbidden();
    }

    public function test_presenza_asincrona_risponde_in_json_con_i_conteggi(): void
    {
        $mario = $this->iscrivi('RSSMRA80A01H501U', 'Mario', 'Rossi');
        $this->iscrivi('VRDNNA85M41F205Z', 'Anna', 'Verdi');
        $url = route('admin.corsi.iscritti.presenza', [$this->corso, $mario]);
        $a = $this->actingAs($this->admin, 'admin');

        $a->putJson($url, ['presente' => 1])->assertOk()
            ->assertJsonPath('presente', true)->assertJsonPath('conteggi.presenti', 1)->assertJsonPath('conteggi.assenti', 1)
            ->assertJsonStructure(['quando']);
        $a->putJson($url, ['presente' => 0])->assertOk()
            ->assertJsonPath('presente', false)->assertJsonPath('quando', null)->assertJsonPath('conteggi.presenti', 0);

        $mario->update(['ritirata_at' => now()]);
        $a->putJson($url, ['presente' => 1])->assertStatus(422)->assertJsonStructure(['message']);
        $this->assertNull($mario->fresh()->presente_at);
    }

    public function test_presenza_asincrona_richiede_sessione_e_permesso(): void
    {
        $mario = $this->iscrivi('RSSMRA80A01H501U', 'Mario', 'Rossi');
        $url = route('admin.corsi.iscritti.presenza', [$this->corso, $mario]);

        $this->putJson($url, ['presente' => 1])->assertUnauthorized();                      // sessione assente o scaduta
        $this->assertNull($mario->fresh()->presente_at);

        $lettore = Admin::create(['name' => 'L', 'email' => 'l@example.test', 'password' => 'x', 'role' => 'editor', 'active' => true, 'permissions' => ['corsi' => ['read']]]);
        $this->actingAs($lettore, 'admin')->putJson($url, ['presente' => 1])->assertForbidden();
        $this->assertNull($mario->fresh()->presente_at);
    }

    public function test_elenco_da_stampare_solo_iscritti_attivi_con_caselle_e_pagamento(): void
    {
        $azienda = DatiFatturazioneCorso::create(['tipo' => 'azienda', 'ragione_sociale' => 'ACME srl', 'partita_iva' => '12345678901', 'metodo_pagamento' => 'Bonifico']);
        $this->iscrivi('RSSMRA80A01H501U', 'Mario', 'Rossi', 'Bonifico', $azienda);
        $this->iscrivi('VRDNNA85M41F205Z', 'Anna', 'Verdi', 'Bonifico', $azienda);
        $this->iscrivi('BNCLGU70B15D612T', 'Luigi', 'Bianchi', 'Contanti');
        $ritirato = $this->iscrivi('NRIPLA70B15D612T', 'Piero', 'Neri', 'POS');
        $ritirato->update(['ritirata_at' => now()]);

        $r = $this->actingAs($this->admin, 'admin')->get(route('admin.corsi.iscritti.stampa', $this->corso))->assertOk();

        $r->assertSeeInOrder(['Bianchi', 'Rossi', 'Verdi'])                    // per cognome
            ->assertSee('RSSMRA80A01H501U')
            ->assertDontSee('Contanti')->assertDontSee('Bonifico')             // il metodo di pagamento sta solo in Pagamenti corsi
            ->assertSee('pagamento di gruppo: ACME srl')                       // pagamento unico condiviso
            ->assertDontSee('Neri')->assertDontSee('POS')                      // ritirati fuori
            ->assertSee('Pagato')->assertSee('Presente')->assertSee('class="box"', false)
            ->assertSee('window.print()', false);
        $this->assertSame(6, substr_count($r->getContent(), 'class="box"'));   // 3 iscritti × (pagato + presente)

        $lettore = Admin::create(['name' => 'L', 'email' => 'l@example.test', 'password' => 'x', 'role' => 'editor', 'active' => true, 'permissions' => ['corsi' => ['read']]]);
        $this->actingAs($lettore, 'admin')->get(route('admin.corsi.iscritti.stampa', $this->corso))->assertOk();   // la lettura basta
    }

    public function test_export_csv_segue_il_filtro_di_stato(): void
    {
        $this->iscrivi('RSSMRA80A01H501U', 'Mario', 'Rossi');
        $this->iscrivi('VRDNNA85M41F205Z', 'Anna', 'Verdi')->update(['ritirata_at' => now()]);
        $a = $this->actingAs($this->admin, 'admin');

        $attivi = $a->get(route('admin.corsi.iscritti.export', [$this->corso, 'csv']))->streamedContent();
        $this->assertStringContainsString('Rossi', $attivi);
        $this->assertStringNotContainsString('Verdi', $attivi);

        $tutti = $a->get(route('admin.corsi.iscritti.export', [$this->corso, 'csv', 'stato' => 'tutti']))->streamedContent();
        $this->assertStringContainsString('Rossi', $tutti);
        $this->assertStringContainsString('Verdi', $tutti);
        $this->assertStringContainsString('Ritirato il', $tutti);

        $ritirati = $a->get(route('admin.corsi.iscritti.export', [$this->corso, 'csv', 'stato' => 'ritirati']))->streamedContent();
        $this->assertStringNotContainsString('Rossi', $ritirati);
        $this->assertStringContainsString('Verdi', $ritirati);
    }

    public function test_pagina_personale_di_chi_si_e_ritirato_non_chiede_presenza_ne_pagamento(): void
    {
        CommitteeInfo::current()->update(['iban' => 'IT60X0542811101000000123456']);
        $mario = $this->iscrivi('RSSMRA80A01H501U', 'Mario', 'Rossi');
        $token = $mario->persona->token;

        $this->get(route('preferenze.show', $token))->assertSee('Presenza da confermare')->assertSee('Come pagare');

        $mario->update(['ritirata_at' => now()]);
        $this->get(route('preferenze.show', $token))
            ->assertSee('Iscrizione ritirata')->assertDontSee('Presenza da confermare')->assertDontSee('Come pagare')->assertDontSee('Conferma presenza e salva');

        $this->post(route('preferenze.consensi', $token), []);
        $this->assertNull($mario->fresh()->presenza_confermata_at);                       // la presenza non si conferma per un ritirato
    }

    public function test_elenco_corsi_conta_solo_gli_iscritti_attivi(): void
    {
        $this->iscrivi('RSSMRA80A01H501U', 'Mario', 'Rossi');
        $this->iscrivi('VRDNNA85M41F205Z', 'Anna', 'Verdi')->update(['ritirata_at' => now()]);

        $this->assertSame(1, $this->corso->iscrizioni()->attive()->count());
        $this->assertSame(1, $this->corso->iscrizioni()->ritirate()->count());
    }
}
