<?php

declare(strict_types=1);

use App\Livewire\Profil\Photo;
use App\Models\PieceJointe;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(fn () => Storage::fake('local'));

it('enregistre, remplace et retire la photo de profil (privée, ré-encodée, une seule)', function () {
    $pair = pair();
    actingAs($pair);
    Livewire::test(Photo::class)->set('photo', UploadedFile::fake()->image('moi.jpg', 60, 60))->call('enregistrer')->assertHasNoErrors();
    $a = $pair->photoProfil()->firstOrFail();
    expect(Storage::disk('local')->exists($a->chemin))->toBeTrue()->and($a->chemin)->toStartWith('pieces/user/');

    Livewire::test(Photo::class)->set('photo', UploadedFile::fake()->image('autre.png', 60, 60))->call('enregistrer')->assertHasNoErrors();
    expect(PieceJointe::count())->toBe(1)->and(Storage::disk('local')->exists($a->chemin))->toBeFalse();

    Livewire::test(Photo::class)->call('retirer');
    expect(PieceJointe::count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('refuse un fichier qui n\'est pas une image et un fichier trop lourd', function () {
    actingAs(pair());
    $faux = UploadedFile::fake()->createWithContent('photo.jpg', '<?php echo 1; ?>');
    Livewire::test(Photo::class)->set('photo', $faux)->call('enregistrer')->assertHasErrors(['photo']);
    Livewire::test(Photo::class)->set('photo', UploadedFile::fake()->create('grosse.jpg', 6000, 'image/jpeg'))->call('enregistrer')->assertHasErrors(['photo']);
    expect(PieceJointe::count())->toBe(0);
});

it('garde la photo privée : l\'intéressé et les administrateurs seulement', function () {
    $pair = pair();
    $autre = pair();
    actingAs($pair);
    Livewire::test(Photo::class)->set('photo', UploadedFile::fake()->image('moi.jpg', 60, 60))->call('enregistrer');
    $piece = $pair->photoProfil()->firstOrFail();

    get(route('pieces.telecharger', ['ulid' => $piece->ulid, 'apercu' => 1]))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    actingAs($autre);
    get(route('pieces.telecharger', $piece->ulid))->assertNotFound();
    actingAs(admin());
    get(route('pieces.telecharger', $piece->ulid))->assertOk();
    auth()->logout();
    get(route('pieces.telecharger', $piece->ulid))->assertRedirect();
});

it('ne laisse agir un utilisateur que sur sa propre photo', function () {
    $a = pair();
    $b = pair();
    actingAs($a);
    Livewire::test(Photo::class)->set('photo', UploadedFile::fake()->image('a.jpg', 60, 60))->call('enregistrer');
    actingAs($b);
    Livewire::test(Photo::class)->call('retirer');
    expect($a->photoProfil()->count())->toBe(1);
});
