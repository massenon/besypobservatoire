<?php

declare(strict_types=1);

use App\Actions\Victimes\GererPiecesJointes;
use App\Domain\Enums\TypeParametre;
use App\Domain\Enums\TypePieceJointe;
use App\Domain\Exceptions\FichierRefuse;
use App\Livewire\Victimes\Fiche;
use App\Models\PieceJointe;
use App\Services\Fichiers\FichiersPrives;
use App\Services\Parametres\Parametres;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

/** TS-07 : téléversements (EX-VIC-05, RG-026). */
beforeEach(function () {
    Storage::fake('local');
    $this->pair = pair();
    $this->victime = victimePour($this->pair);
    $this->service = app(FichiersPrives::class);
});

function fichierTexte(string $nom, string $contenu, string $mime = 'image/jpeg'): UploadedFile
{
    $chemin = dossierTemporaire().DIRECTORY_SEPARATOR.'f'.bin2hex(random_bytes(4));
    file_put_contents($chemin, $contenu);

    return new UploadedFile($chemin, $nom, $mime, null, true);
}

it('refuse les noms exécutables, doubles extensions et traversées de chemin', function (string $nom) {
    $image = UploadedFile::fake()->image('ok.jpg');
    $piege = new UploadedFile($image->getRealPath(), $nom, 'image/jpeg', null, true);
    expect(fn () => $this->service->stocker($piege, $this->victime, TypePieceJointe::Document))->toThrow(FichierRefuse::class);
    expect(PieceJointe::count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBe([]);
})->with(['webshell.php', 'photo.php.jpg', 'photo.jpg.phtml', 'a.PHP', 'x.svg', 'x.html', 'run.exe', 'a.jpg.js']);

it('refuse un contenu qui n\'est pas une image ou un PDF, quelle que soit l\'extension ou le MIME déclaré', function () {
    expect(fn () => $this->service->stocker(fichierTexte('photo.jpg', '<?php system($_GET["c"]); ?>'), $this->victime, TypePieceJointe::Document))->toThrow(FichierRefuse::class);
    expect(fn () => $this->service->stocker(fichierTexte('p.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'image/png'), $this->victime, TypePieceJointe::Document))->toThrow(FichierRefuse::class);
    expect(fn () => $this->service->stocker(fichierTexte('p.pdf', 'MZ not a pdf', 'application/pdf'), $this->victime, TypePieceJointe::Document))->toThrow(FichierRefuse::class);
    expect(PieceJointe::count())->toBe(0);
});

it('refuse un fichier de plus de 5 Mo et un fichier vide', function () {
    $gros = fichierTexte('gros.pdf', "%PDF-1.4\n".str_repeat('a', 5 * 1024 * 1024 + 10), 'application/pdf');
    expect(fn () => $this->service->stocker($gros, $this->victime, TypePieceJointe::Document))->toThrow(FichierRefuse::class, 'dépasse');
    expect(fn () => $this->service->stocker(fichierTexte('v.pdf', ''), $this->victime, TypePieceJointe::Document))->toThrow(FichierRefuse::class);
});

it('refuse un PDF à contenu actif (JavaScript, lancement, fichier incorporé)', function (string $marqueur) {
    $pdf = fichierTexte('actif.pdf', "%PDF-1.4\n1 0 obj << /Type /Catalog {$marqueur} >> endobj\n%%EOF", 'application/pdf');
    expect(fn () => $this->service->stocker($pdf, $this->victime, TypePieceJointe::Document))->toThrow(FichierRefuse::class, 'éléments actifs');
})->with(['/JavaScript (alert(1))', '/JS (x)', '/Launch', '/OpenAction 2 0 R', '/EmbeddedFile']);

it('neutralise une traversée de chemin dans le nom : seul le nom de base est lu, le chemin est généré', function () {
    $image = UploadedFile::fake()->image('ok.jpg', 20, 20);
    $piege = new UploadedFile($image->getRealPath(), '../../etc/passwd.jpg', 'image/jpeg', null, true);
    $piece = $this->service->stocker($piege, $this->victime, TypePieceJointe::Document, $this->pair);
    expect($piece->chemin)->not->toContain('passwd')->not->toContain('..');
});

it('ré-encode une image : polyglotte neutralisé, nom généré, stockage privé hors webroot', function () {
    $image = UploadedFile::fake()->image('vraie.jpg', 40, 40);
    $contenu = (string) file_get_contents($image->getRealPath()).'<?php echo "PWNED"; ?>';
    $piege = fichierTexte('Photo de moi (1).jpg', $contenu);

    $piece = $this->service->stocker($piege, $this->victime, TypePieceJointe::Document, $this->pair);
    $stocke = Storage::disk('local')->get($piece->chemin);
    expect($stocke)->not->toContain('PWNED')->not->toContain('<?php')
        ->and($piece->mime)->toBe('image/jpeg')
        ->and($piece->chemin)->toMatch('#^pieces/victime/\d{4}/\d{2}/[0-9a-z]{26}\.jpg$#')
        ->and($piece->chemin)->not->toContain('Photo')
        ->and($piece->nom_original)->toBe('Photo de moi 1.jpg')
        ->and($piece->sha256)->toBe(hash('sha256', $stocke))
        ->and($piece->taille)->toBe(strlen($stocke));
    expect(file_exists(public_path($piece->chemin)))->toBeFalse();
    expect(getimagesizefromstring($stocke))->not->toBeFalse();
});

it('accepte un PDF sain tel quel', function () {
    $piece = $this->service->stocker(fichierTexte('attestation.pdf', "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF", 'application/pdf'), $this->victime, TypePieceJointe::Document, $this->pair);
    expect($piece->mime)->toBe('application/pdf')->and($piece->chemin)->toEndWith('.pdf');
});

it('chiffre le nom d\'origine en base', function () {
    $piece = $this->service->stocker(UploadedFile::fake()->image('confidentiel.png', 20, 20), $this->victime, TypePieceJointe::Document, $this->pair);
    expect(DB::table('pieces_jointes')->where('id', $piece->id)->value('nom_original'))->not->toContain('confidentiel');
});

it('ajoute et retire une pièce depuis la fiche, avec le fichier physique', function () {
    actingAs($this->pair);
    $t = Livewire::test(Fiche::class, ['victime' => $this->victime->ulid])->set('onglet', 'pieces')
        ->set('fichier', UploadedFile::fake()->image('justif.png', 30, 30))->call('ajouterPiece')->assertHasNoErrors();
    $piece = PieceJointe::query()->firstOrFail();
    expect(Storage::disk('local')->exists($piece->chemin))->toBeTrue();
    $t->call('retirerPieceConfirmee', $piece->ulid);
    expect(Storage::disk('local')->exists($piece->chemin))->toBeFalse()->and(PieceJointe::count())->toBe(0);
});

it('refuse une photo si le paramètre est désactivé ou pour un mineur', function () {
    actingAs($this->pair);
    Livewire::test(Fiche::class, ['victime' => $this->victime->ulid])->set('onglet', 'pieces')->set('typePiece', 'photo')
        ->set('fichier', UploadedFile::fake()->image('p.jpg', 30, 30))->call('ajouterPiece')->assertHasErrors(['fichier']);
    app(Parametres::class)->definir('securite.photos_autorisees', 'securite', 'true', TypeParametre::Booleen);
    Livewire::test(Fiche::class, ['victime' => $this->victime->ulid])->set('onglet', 'pieces')->set('typePiece', 'photo')
        ->set('fichier', UploadedFile::fake()->image('p.jpg', 30, 30))->call('ajouterPiece')->assertHasNoErrors();
    $mineure = victimePour($pair = pairFormeMineurs(), ['date_naissance' => now()->subYears(12)->format('Y-m-d')]);
    actingAs($pair);
    Livewire::test(Fiche::class, ['victime' => $mineure->ulid])->set('onglet', 'pieces')->set('typePiece', 'photo')
        ->set('fichier', UploadedFile::fake()->image('p.jpg', 30, 30))->call('ajouterPiece')->assertHasErrors(['fichier']);
});

it('remplace l\'ancienne photo par la nouvelle (une seule photo)', function () {
    app(Parametres::class)->definir('securite.photos_autorisees', 'securite', 'true', TypeParametre::Booleen);
    $action = app(GererPiecesJointes::class);
    $a = $action->ajouter($this->victime, UploadedFile::fake()->image('1.jpg', 30, 30), TypePieceJointe::Photo, $this->pair);
    $b = $action->ajouter($this->victime, UploadedFile::fake()->image('2.jpg', 30, 30), TypePieceJointe::Photo, $this->pair);
    expect(Storage::disk('local')->exists($a->chemin))->toBeFalse()->and(Storage::disk('local')->exists($b->chemin))->toBeTrue()
        ->and($this->victime->piecesJointes()->count())->toBe(1);
});
