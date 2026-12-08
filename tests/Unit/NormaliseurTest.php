<?php

declare(strict_types=1);

use App\Domain\Enums\Genre;
use App\Domain\Enums\SituationMatrimoniale;
use App\Services\ImportLegacy\Normaliseur;

it('décode les entités HTML en une seule passe et supprime les balises', function () {
    expect(Normaliseur::texteLibre('Il m&#039;a dit &lt;b&gt;&amp; ok&lt;/b&gt;'))->toBe('Il m\'a dit & ok')
        ->and(Normaliseur::texteLibre('<script>x</script>Texte'))->toBe('xTexte')
        ->and(Normaliseur::texteLibre('&amp;amp;'))->toBe('&amp;')
        ->and(Normaliseur::texteLibre('   '))->toBeNull();
});

it('normalise les téléphones en E.164 et rejette les invalides', function () {
    expect(Normaliseur::telephone('97000001'))->toBe('+22997000001')
        ->and(Normaliseur::telephone('+229 97 00 00 02'))->toBe('+22997000002')
        ->and(Normaliseur::telephone('00229 97 00 00 03'))->toBe('+22997000003')
        ->and(Normaliseur::telephone('abc'))->toBeNull()
        ->and(Normaliseur::telephone('123'))->toBeNull()
        ->and(Normaliseur::telephone(null))->toBeNull();
});

it('valide les e-mails, genres, situations et dates', function () {
    expect(Normaliseur::email(' A@Exemple.INVALID '))->toBe('a@exemple.invalid')->and(Normaliseur::email('pas-un-email'))->toBeNull()
        ->and(Normaliseur::genre('Masculin'))->toBe(Genre::Masculin)->and(Normaliseur::genre('Féminin'))->toBe(Genre::Feminin)->and(Normaliseur::genre('?'))->toBe(Genre::NonPrecise)
        ->and(Normaliseur::situation('Célibataire')[0])->toBe(SituationMatrimoniale::Celibataire)
        ->and(Normaliseur::situation('marié(e)')[0])->toBe(SituationMatrimoniale::Marie)
        ->and(Normaliseur::situation('bizarre'))->toBe([SituationMatrimoniale::NonPrecise, true])
        ->and(Normaliseur::situation(''))->toBe([SituationMatrimoniale::NonPrecise, false])
        ->and(Normaliseur::date('0000-00-00'))->toBeNull()->and(Normaliseur::date('2999-01-01'))->toBeNull()->and(Normaliseur::date('n\'importe quoi'))->toBeNull()
        ->and(Normaliseur::date('2024-02-03 10:00:00')?->toDateString())->toBe('2024-02-03')
        ->and(Normaliseur::heure('14:30'))->toBe('14:30:00')->and(Normaliseur::heure('x'))->toBeNull()
        ->and(Normaliseur::nomPhoto('user.jpg'))->toBeNull()->and(Normaliseur::nomPhoto('../../etc/passwd'))->toBeNull()->and(Normaliseur::nomPhoto('a/b/photo.PNG'))->toBe('photo.PNG');
});

it('convertit un texte latin1 en UTF-8', function () {
    expect(Normaliseur::utf8("caf\xE9"))->toBe('café')->and(Normaliseur::utf8('café'))->toBe('café');
});
