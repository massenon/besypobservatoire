<?php

declare(strict_types=1);

use App\Services\ImportLegacy\Source\SourceDumpSql;
use Tests\Fixtures\LegacyDumpFactory;

it('lit colonnes et lignes d\'un dump mysqldump fictif, y compris échappements et NULL', function () {
    $source = new SourceDumpSql(LegacyDumpFactory::ecrire(dossierTemporaire()));

    expect($source->colonnes('admin'))->toContain('id_admin', 'email', 'type_admin')
        ->and($source->colonnes('table_inexistante'))->toBeNull();

    $logs = iterator_to_array($source->lignes('logs'), false);
    expect($logs)->toHaveCount(3)
        ->and($logs[1]['activity'])->toBe('Action d\'un admin inconnu')
        ->and($logs[2]['created_at'])->toBeNull()
        ->and($logs[0]['id'])->toBe(1);

    $admins = iterator_to_array($source->lignes('admin'), false);
    expect($admins)->toHaveCount(6)->and($admins[2]['phonenumber'])->toBeNull()->and($admins[0]['password'])->toBe('HASH-SYNTHETIQUE-1');
});

it('lit un dump compressé et calcule son empreinte sans l\'exposer', function () {
    $dossier = dossierTemporaire();
    $gz = new SourceDumpSql(LegacyDumpFactory::ecrire($dossier, true));
    $brut = new SourceDumpSql(LegacyDumpFactory::ecrire($dossier));

    expect(iterator_to_array($gz->lignes('cas'), false))->toHaveCount(5)
        ->and($gz->empreinte())->toHaveLength(64)->and($gz->empreinte())->not->toBe($brut->empreinte());
});

it('gère apostrophes doublées, barres obliques, retours à la ligne, commentaires et hexadécimal', function () {
    $dossier = dossierTemporaire();
    $chemin = $dossier.'/petit.sql';
    file_put_contents($chemin, <<<'SQL'
-- commentaire ; avec point-virgule
/*!40101 SET NAMES utf8 */;
CREATE TABLE `t` (
  `a` int(11) NOT NULL,
  `b` varchar(50) DEFAULT 'x;y',
  `c` text,
  PRIMARY KEY (`a`),
  KEY `k` (`b`)
) ENGINE=InnoDB;
INSERT INTO `t` (`c`,`a`) VALUES ('l''apostrophe ; et \\ barre','1'),(NULL,2);
INSERT INTO `t` VALUES (3,'ligne\nsuivante','virgule, (parenthèse)'),(4,0x41424344,-1.5);
SQL);

    $lignes = iterator_to_array((new SourceDumpSql($chemin))->lignes('t'), false);

    expect($lignes)->toHaveCount(4)
        ->and($lignes[0])->toBe(['c' => 'l\'apostrophe ; et \\ barre', 'a' => '1'])
        ->and($lignes[1]['c'])->toBeNull()
        ->and($lignes[2]['b'])->toBe("ligne\nsuivante")->and($lignes[2]['c'])->toBe('virgule, (parenthèse)')
        ->and($lignes[3]['b'])->toBe('ABCD')->and($lignes[3]['c'])->toBe(-1.5);
});

it('refuse un dump introuvable', function () {
    expect(fn () => new SourceDumpSql('/chemin/inexistant.sql'))->toThrow(RuntimeException::class);
});
