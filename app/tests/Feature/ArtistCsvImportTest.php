<?php

namespace Tests\Feature;

use App\Models\{User,Store,Album,Offer};
use App\Services\{ArtistCsvImport,AlbumArtists};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ArtistCsvImportTest extends TestCase
{
    use RefreshDatabase;

    private function upload(string $lines)
    {
        $csv="\xEF\xBB\xBFArtista;Discos;Accion;Artistas_vinculados;Motivo;Ranking\r\n".$lines;
        return $this->post(route('admin.artists.csv.upload'),['csv'=>UploadedFile::fake()->createWithContent('artistas.csv',$csv)]);
    }

    public function test_csv_preview_and_confirm_do_not_apply_unselected_or_uncertain_names(): void
    {
        $this->get(route('admin.artists.csv.index'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create());
        $this->get(route('admin.artists.index'))->assertSee('Importar CSV');
        $this->get(route('admin.artists.albums'))->assertOk()->assertSee('Importar artistas')
            ->assertSee(route('admin.artists.csv.index'));
        $this->get(route('admin.artists.csv.index'))->assertOk()->assertSee('Crear vista previa');
        $source=$this->album('Ana Belen*','Solo');
        $this->album('Ana Belén','Otro');
        $mistake=$this->album('Banda Xx','Vivo');
        $this->album('Autor dudoso','Dudas');
        $this->album('Créditos orquesta','Concierto');
        $this->upload("Ana Belen*;1;UNIFICAR;Ana Belén;\"Dos variantes; revisar\";0\n".
            "Ana Belén;1;CONSERVAR;Ana Belén;Principal;0\n".
            "Banda Xx;1;CORREGIR;Banda X;Errata;0\n".
            "Autor dudoso;1;REVISAR;Indefinido;Sin datos;0\n".
            "Créditos orquesta;1;CORREGIR;Varios Interpretes;Genérico;0\n")->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('Ana Belen*',$source->fresh()->artist);
        $id=DB::table('artist_csv_imports')->value('id');
        $show=route('admin.artists.csv.show',$id);
        $submit=route('admin.artists.csv.confirm',$id);
        $this->get($show)->assertOk()->assertSee('Ana Belen*')->assertSee('Dos variantes; revisar');
        $this->get($show.'?status=pending')->assertOk()->assertSee('Autor dudoso')->assertSee('Créditos orquesta');
        $rows=DB::table('artist_csv_rows')->pluck('id','artist');
        $this->assertSame(4,$rows->count());
        $data=['mode'=>'changes','rows'=>[$rows['Ana Belen*']]];
        $this->post($submit,$data)->assertSessionHasErrors('confirm');
        $this->post($submit,['mode'=>'changes','rows'=>[$rows['Autor dudoso']],'confirm'=>1])->assertSessionHasErrors('csv');
        $this->from($show)->post($submit,$data+['confirm'=>1])->assertSessionHasNoErrors()->assertRedirect($show);
        $this->assertSame('Ana Belén',$source->fresh()->artist);
        $this->assertSame('Ana Belen*',$source->fresh()->original_artist);
        $this->assertSame('Ana Belén',$this->album('Ana Belen*','Otro álbum')->artist);
        $this->assertSame('Banda Xx',$mistake->fresh()->artist);
        $this->post($submit,$data+['confirm'=>1])->assertSessionHasErrors('csv');
        $this->post($submit,['mode'=>'changes','rows'=>[$rows['Banda Xx']],'confirm'=>1])->assertSessionHasNoErrors();
        $this->assertSame('Banda X',$mistake->fresh()->artist);
        $this->actingAs(User::factory()->create());
        $this->get($show)->assertNotFound();
        $this->post($submit,$data+['confirm'=>1])->assertNotFound();
    }

    public function test_separate_sessions_can_approve_the_remaining_discs_of_the_same_collaboration(): void
    {
        $this->actingAs(User::factory()->create());
        $this->album('Luz','Solista');
        $this->album('Pablo','Otro');
        $one=$this->album('Luz y Pablo','Compartido');
        $two=$this->album('Luz y Pablo','En directo');
        $this->upload("Luz y Pablo;2;VINCULAR;Luz|>Pablo;Comprobar;0\n")->assertSessionHasNoErrors();
        $url=route('admin.artists.csv.confirm',1);
        foreach ([$one,$two] as $disc) {
            $row=DB::table('artist_csv_rows')->where('album_id',$disc->id)->value('id');
            $this->post($url,['mode'=>'changes','rows'=>[$row],'confirm'=>1])->assertSessionHasNoErrors();
            $this->assertSame(['Luz','Pablo'],AlbumArtists::names([$disc->id])[$disc->id]);
        }
    }

    public function test_a_changed_catalogue_rolls_back_the_whole_selection(): void
    {
        $this->actingAs(User::factory()->create());
        $one=$this->album('Primeroo','Uno');
        $this->album('Segundoo','Dos');
        $this->upload("Primeroo;1;CORREGIR;Primero;Errata;0\nSegundoo;1;CORREGIR;Segundo;Errata;0\n")
            ->assertSessionHasNoErrors();
        $this->album('Segundoo','Tres');
        $ids=DB::table('artist_csv_rows')->pluck('id')->all();
        $this->post(route('admin.artists.csv.confirm',1),['mode'=>'changes','rows'=>$ids,'confirm'=>1])
            ->assertSessionHasErrors('csv');
        $this->assertSame('Primeroo',$one->fresh()->artist);
        $this->assertDatabaseCount('artist_name_rules',0);
        $this->assertSame(2,DB::table('artist_csv_rows')->where('status','ready')->count());
    }

    public function test_each_disc_requires_separate_approval_and_existing_links_are_protected(): void
    {
        $this->actingAs(User::factory()->create());
        $this->album('Ana','A');
        $this->album('Víctor','B');
        $one=$this->album('Ana / Víctor','Dúo');
        $two=$this->album('Ana / Víctor','Otro');
        $this->upload("Ana / Víctor;2;VINCULAR;Ana|>Víctor;Verificar;0\n")->assertSessionHasNoErrors();
        $rows=DB::table('artist_csv_rows')->pluck('id','album_id');
        $this->assertCount(2,$rows);
        $show=route('admin.artists.csv.show',1);
        $this->get($show)->assertOk()->assertSee('Dúo')->assertSee('Otro');
        $url=route('admin.artists.csv.confirm',1);
        $this->from($show)->post($url,['mode'=>'changes','rows'=>[$rows[$one->id]],'confirm'=>1])->assertSessionHasNoErrors();
        $this->assertSame([$one->id=>['Ana','Víctor']],AlbumArtists::names([$one->id,$two->id]));
        AlbumArtists::save($two,['Ana']);
        $this->post($url,['mode'=>'changes','rows'=>[$rows[$two->id]],'confirm'=>1])->assertSessionHasErrors('csv');
        $this->assertSame(['Ana'],AlbumArtists::names([$two->id])[$two->id]);
        $this->post($url,['mode'=>'pending','rows'=>[$rows[$two->id]],'confirm'=>1])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('artist_csv_rows',['album_id'=>$two->id,'status'=>'pending']);
    }

    public function test_ranking_is_confirmed_separately_and_requires_all_200_unique_positions(): void
    {
        $this->actingAs(User::factory()->create());
        $this->album('Artista 1','Disco');
        $csv='';
        for ($i=1;$i<=200;$i++) $csv.="Artista $i;1;CONSERVAR;Artista $i;Nombre;$i\n";
        $this->upload("Artista 1;1;CONSERVAR;Artista 1;Nombre;1\n")->assertSessionHasErrors('csv');
        $this->upload($csv."Extra;1;CONSERVAR;Extra;Duplicado;200\n")->assertSessionHasErrors('csv');
        $this->assertDatabaseCount('artist_csv_imports',0);
        $this->upload($csv."Sin ranking;1;CONSERVAR;Sin ranking;Fuera;0\n")->assertSessionHasNoErrors();
        $this->assertCount(0,ArtistCsvImport::ranking());
        $this->get(route('admin.artists.csv.show',[1,'status'=>'ranking']))->assertOk()->assertSee('Artista 200')->assertDontSee('Sin ranking');
        $this->post(route('admin.artists.csv.confirm',1),['mode'=>'ranking','confirm'=>1])->assertSessionHasNoErrors();
        $top=ArtistCsvImport::ranking();
        $this->assertCount(200,$top);
        $this->assertSame('Artista 1',$top->first()->current_artist);
        $this->assertSame(200,$top->last()->ranking);
        $this->get(route('admin.artists.csv.index'))->assertOk()->assertSee('Artista 200');
        $this->assertDatabaseCount('artist_name_rules',0);
    }
    public function test_bulk_approval_is_bounded_resumable_and_never_changes_pending_or_ranking(): void
    {
        $owner=User::factory()->create();
        $this->actingAs($owner);
        $csv='';
        for ($i=1;$i<=26;$i++) {
            $this->album("Origen $i","Disco $i");
            $csv.="Origen $i;1;CORREGIR;Destino $i;Ortografía;0\n";
        }
        $this->album('Incierto','Sin confirmar');
        $csv.="Incierto;1;REVISAR;Indefinido;Duda;0\n";
        for ($i=1;$i<=200;$i++) $csv.="Top $i;1;CONSERVAR;Top $i;Puesto;$i\n";
        $this->upload($csv)->assertSessionHasNoErrors();
        $this->post(route('admin.artists.csv.confirm',1),['mode'=>'ranking','confirm'=>1])->assertSessionHasNoErrors();
        $saved=DB::table('artist_csv_imports')->value('ranked_at');
        $pending=DB::table('artist_csv_rows')->where('status','pending')->orderBy('id');
        $before=(clone $pending)->get()->toJson();
        $this->get(route('admin.artists.csv.show',[1,'page'=>2,'q'=>'Origen 26']))
            ->assertOk()->assertSee('Confirmar todas (26)')->assertSee('Pausar');
        $url=route('admin.artists.csv.batch',1);
        $data=['confirm'=>1,'remaining'=>26];
        $this->postJson($url,['remaining'=>26])->assertUnprocessable();
        $this->actingAs(User::factory()->create())->postJson($url,$data)->assertNotFound();
        $this->actingAs($owner)->postJson($url,$data)->assertOk()
            ->assertJson(['applied'=>15,'remaining'=>11,'skipped'=>0]);
        $this->postJson($url,$data)->assertUnprocessable();
        $this->assertSame(15,DB::table('artist_csv_rows')->where('status','applied')->count());
        $this->get(route('admin.artists.csv.show',1))->assertSee('Confirmar todas (11)');
        $this->postJson($url,['confirm'=>1,'remaining'=>11])->assertOk()
            ->assertJson(['applied'=>11,'remaining'=>0,'skipped'=>0]);
        $this->assertSame(26,Album::where('artist','like','Destino %')->count());
        $this->assertSame($before,$pending->get()->toJson());
        $this->assertSame($saved,DB::table('artist_csv_imports')->value('ranked_at'));
        $this->assertCount(200,ArtistCsvImport::ranking());
        $this->get(route('admin.artists.csv.show',1))->assertDontSee('Confirmar todas (');
    }

    public function test_bulk_approval_isolates_conflicts_and_preserves_individual_disc_checks(): void
    {
        $this->actingAs(User::factory()->create());
        $this->album('Luz','Uno');
        $this->album('Pablo','Dos');
        $one=$this->album('Luz / Pablo','En vivo');
        $two=$this->album('Luz / Pablo','Otro');
        $old=$this->album('Variannte','A');
        $this->upload("Luz / Pablo;2;VINCULAR;Luz|>Pablo;Dúo;0\nVariannte;1;CORREGIR;Variante;Error;0\n")
            ->assertSessionHasNoErrors();
        AlbumArtists::save($two,['Pablo']);
        $this->postJson(route('admin.artists.csv.batch',1),['confirm'=>1,'remaining'=>3])
            ->assertOk()->assertJson(['applied'=>2,'skipped'=>1,'remaining'=>0]);
        $this->assertSame('Variante',$old->fresh()->artist);
        $this->assertSame(['Luz','Pablo'],AlbumArtists::names([$one->id])[$one->id]);
        $this->assertSame(['Pablo'],AlbumArtists::names([$two->id])[$two->id]);
        $this->assertDatabaseHas('artist_csv_rows',['album_id'=>$two->id,'status'=>'ready']);
        $this->assertDatabaseMissing('artist_csv_rows',['status'=>'pending']);
        $this->get(route('admin.artists.csv.show',1))->assertSee('conflicto')->assertDontSee('Confirmar todas (');
    }

    private function album(string $artist, string $title): Album
    {
        $store = Store::firstOrCreate(['url'=>'https://music.example'],['name'=>'Tienda','platform'=>'shopify']);
        $album = Album::create(['artist'=>$artist,'title'=>$title,'match_key'=>hash('sha256',$artist.'|'.$title)]);
        Offer::create(['store_id'=>$store->id,'album_id'=>$album->id,'external_id'=>(string)$album->id,
            'url'=>'https://music.example/'.$album->slug,'image'=>'https://music.example/'.$album->slug.'.jpg',
            'title'=>$title,'format'=>'cd','price'=>10000,'currency'=>'CLP','availability'=>'in_stock','checked_at'=>now()]);

        return $album;
    }
}
