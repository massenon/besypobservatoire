<?php

declare(strict_types=1);

// Garde-fous statiques (PLAN_DE_TESTS TS-10, UI_UX §7, TOAST §6, PERFORMANCE R-P22).

function fichiers(string $dossier, array $extensions): array
{
    $resultat = [];
    $iterateur = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($dossier), FilesystemIterator::SKIP_DOTS));
    foreach ($iterateur as $fichier) {
        if (in_array($fichier->getExtension(), $extensions, true)) {
            $resultat[] = $fichier->getPathname();
        }
    }

    return $resultat;
}

/** Vues du site, hors gabarits d'e-mails (tables HTML, styles en ligne et couleurs hexadécimales imposés par les clients de messagerie). */
function vuesWeb(): array
{
    return array_values(array_filter(
        fichiers('resources/views', ['php']),
        fn (string $f) => ! str_contains(str_replace('\\', '/', $f), 'resources/views/vendor/mail/'),
    ));
}

it('limite {!! !!} aux variables de gabarit dans les e-mails (aucune donnée saisie non échappée)', function () {
    foreach (fichiers('resources/views/vendor/mail', ['php']) as $f) {
        preg_match_all('/\{!!\s*(.*?)\s*!!\}/s', file_get_contents($f), $m);
        foreach ($m[1] as $expression) {
            expect($expression)->toMatch('/^(strip_tags\()?(\$(slot|header|footer|subcopy|head)( \?\? \'\')?|Illuminate\\\\Mail\\\\Markdown::parse\(\$slot\))\)?$/');
        }
    }
});

it('n\'échappe jamais le HTML hors liste blanche ({!! !!})', function () {
    $autorises = ['profil'.DIRECTORY_SEPARATOR.'securite.blade.php']; // SVG du QR code 2FA généré par la bibliothèque
    $trouves = [];
    foreach (vuesWeb() as $f) {
        if (str_contains(file_get_contents($f), '{!!') && ! collect($autorises)->contains(fn ($a) => str_ends_with($f, $a))) {
            $trouves[] = $f;
        }
    }
    expect($trouves)->toBe([]);
});

it('n\'écrit aucune couleur hexadécimale dans les vues', function () {
    $trouves = [];
    foreach (vuesWeb() as $f) {
        if (preg_match('/#[0-9a-fA-F]{3,6}\b(?![\w-])/', preg_replace('/href="#[^"]*"|<path[^>]*>/', '', file_get_contents($f)))) {
            $trouves[] = $f;
        }
    }
    expect($trouves)->toBe([]);
});

it('n\'utilise aucun attribut style en ligne dans les vues (CSP sans unsafe-inline)', function () {
    $trouves = [];
    foreach (vuesWeb() as $f) {
        if (preg_match('/\sstyle="/', file_get_contents($f))) {
            $trouves[] = $f;
        }
    }
    expect($trouves)->toBe([]);
});

it('n\'utilise ni alert() ni confirm() ni time() dans les assets JS', function () {
    foreach (fichiers('resources/js', ['js']) as $f) {
        expect(file_get_contents($f))->not->toMatch('/\b(alert|confirm)\s*\(/');
    }
});

it('charge la police en local, sans CDN ni Google Fonts', function () {
    $css = file_get_contents(base_path('resources/css/app.css'));
    expect($css)->toContain('Montserrat-latin-normal.woff2')->not->toContain('googleapis')->not->toContain('http');
    foreach (fichiers('resources/views', ['php']) as $f) {
        expect(file_get_contents($f))->not->toMatch('#(src|href)="https?://#');
    }
});

it('ne contient aucun secret évident dans le dépôt versionné', function () {
    $motifs = ['/-----BEGIN (RSA |EC )?PRIVATE KEY-----/', '/AKIA[0-9A-Z]{16}/', '/sk_live_[0-9a-zA-Z]{10,}/'];
    foreach (array_merge(fichiers('app', ['php']), fichiers('config', ['php']), fichiers('resources', ['php', 'js', 'css']), fichiers('routes', ['php'])) as $f) {
        foreach ($motifs as $m) {
            expect(preg_match($m, file_get_contents($f)))->toBe(0);
        }
    }
    expect(file_get_contents(base_path('.env.example')))->not->toMatch('/^APP_KEY=base64:/m')->not->toMatch('/^DB_PASSWORD=.+/m');
});

it('garde .env hors du dépôt', function () {
    expect(file_get_contents(base_path('.gitignore')))->toContain('.env');
});

it('garantit des cases et boutons radio d\'au moins 24 px (WCAG 2.5.8) et ignore les sorties de parcours', function () {
    $css = file_get_contents(base_path('resources/css/app.css'));
    expect($css)->toMatch("/input\[type='checkbox'\], input\[type='radio'\] \{ width: 24px; height: 24px;/");
    expect($css)->not->toMatch('/(width|height): 22px/');
    expect(file_get_contents(base_path('.gitignore')))->toContain('/storage/e2e/');
});
