<?php

declare(strict_types=1);

namespace App\Services\Fichiers;

use App\Domain\Enums\TypePieceJointe;
use App\Domain\Exceptions\FichierRefuse;
use App\Models\PieceJointe;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Stockage des pièces jointes sur le disque PRIVÉ (RG-026, EX-VIC-05, TS-07) : jamais sous le webroot, nom généré,
 * type déterminé par le CONTENU (pas par l'extension ni le MIME déclaré), taille bornée, nom d'origine à double extension
 * exécutable refusé, images ré-encodées (métadonnées EXIF et contenu piégé supprimés), PDF à contenu actif refusé.
 * Le téléchargement passe uniquement par `PieceJointeController` (autorisation par Policy).
 */
final class FichiersPrives
{
    public const DISQUE = 'local';

    public const TAILLE_MAX_MO = 5;

    /** Extensions interdites partout dans le nom d'origine (`photo.php.jpg` compris). */
    private const EXTENSIONS_INTERDITES = ['php', 'phtml', 'phar', 'php3', 'php4', 'php5', 'php7', 'php8', 'pht', 'phps', 'exe', 'bat', 'cmd', 'com', 'sh', 'js', 'mjs', 'html', 'htm', 'svg', 'htaccess', 'jar', 'dll', 'vbs', 'ps1', 'cgi', 'pl', 'py', 'asp', 'aspx', 'jsp'];

    private const TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    /** Marqueurs PDF actifs : scripts, lancement, fichiers incorporés, actions automatiques. */
    private const PDF_ACTIFS = ['/JavaScript', '/JS', '/Launch', '/EmbeddedFile', '/OpenAction', '/AA', '/RichMedia', '/XFA', '/SubmitForm', '/ImportData'];

    public function stocker(UploadedFile $fichier, Model $objet, TypePieceJointe $type, ?User $par = null): PieceJointe
    {
        $chemin = $fichier->getRealPath();
        if (! $fichier->isValid() || $chemin === false || ! is_file($chemin)) {
            throw FichierRefuse::illisible();
        }
        $taille = (int) filesize($chemin);
        if ($taille === 0) {
            throw FichierRefuse::illisible();
        }
        if ($taille > self::TAILLE_MAX_MO * 1024 * 1024) {
            throw FichierRefuse::taille(self::TAILLE_MAX_MO);
        }
        $this->verifierNom($fichier->getClientOriginalName());

        $mime = $this->mimeReel($chemin);
        if ($mime === null) {
            throw FichierRefuse::type();
        }
        if ($type === TypePieceJointe::Photo && ! str_starts_with($mime, 'image/')) {
            throw FichierRefuse::type();
        }

        $contenu = str_starts_with($mime, 'image/') ? $this->reencoderImage($chemin, $mime) : $this->controlerPdf($chemin);
        $extension = self::TYPES[$mime];
        $morph = $objet->getMorphClass();
        $relatif = 'pieces/'.strtolower(preg_replace('/[^A-Za-z0-9]/', '', class_basename($morph)) ?: 'objet').'/'.now()->format('Y/m').'/'.Str::lower((string) Str::ulid()).'.'.$extension;

        if (! Storage::disk(self::DISQUE)->put($relatif, $contenu)) {
            throw FichierRefuse::illisible();
        }

        $piece = new PieceJointe;
        $piece->forceFill([
            'attachable_type' => $morph,
            'attachable_id' => $objet->getKey(),
            'nom_original' => $this->nomAffiche($fichier->getClientOriginalName(), $extension),
            'chemin' => $relatif,
            'mime' => $mime,
            'taille' => strlen($contenu),
            'sha256' => hash('sha256', $contenu),
            'type' => $type,
            'ajoute_par_id' => $par?->id,
        ])->save();

        return $piece;
    }

    public function supprimerFichier(PieceJointe $piece): void
    {
        Storage::disk(self::DISQUE)->delete($piece->chemin);
    }

    public function existe(PieceJointe $piece): bool
    {
        return Storage::disk(self::DISQUE)->exists($piece->chemin);
    }

    /** @return resource|null */
    public function flux(PieceJointe $piece)
    {
        return Storage::disk(self::DISQUE)->readStream($piece->chemin);
    }

    private function mimeReel(string $chemin): ?string
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        try {
            $mime = @$finfo->file($chemin);
        } catch (\Throwable) {
            return null;
        }

        return is_string($mime) && isset(self::TYPES[$mime]) ? $mime : null;
    }

    private function verifierNom(string $nom): void
    {
        $nom = mb_strtolower($nom);
        if ($nom === '' || mb_strlen($nom) > 255 || preg_match('/[\x00-\x1f\/\\\\]/u', $nom) === 1 || str_contains($nom, '..')) {
            throw FichierRefuse::nomSuspect();
        }
        foreach (explode('.', $nom) as $segment) {
            if (in_array(trim($segment), self::EXTENSIONS_INTERDITES, true)) {
                throw FichierRefuse::nomSuspect();
            }
        }
    }

    /** Nom d'origine conservé pour l'affichage seulement (chiffré en base), assaini et borné. */
    private function nomAffiche(string $nom, string $extension): string
    {
        $base = Str::of(pathinfo($nom, PATHINFO_FILENAME))->ascii()->replaceMatches('/[^A-Za-z0-9 _\-]/', '')->squish()->limit(80, '')->toString();

        return ($base === '' ? 'fichier' : $base).'.'.$extension;
    }

    /** Décode puis ré-encode : supprime EXIF, commentaires et toute charge utile ajoutée après les données d'image. */
    private function reencoderImage(string $chemin, string $mime): string
    {
        $brut = (string) file_get_contents($chemin);
        $info = @getimagesizefromstring($brut);
        if ($info === false || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > 40_000_000) {
            throw FichierRefuse::illisible();
        }
        $image = @imagecreatefromstring($brut);
        if ($image === false) {
            throw FichierRefuse::illisible();
        }

        ob_start();
        try {
            match ($mime) {
                'image/png' => $this->ecrirePng($image),
                'image/webp' => imagewebp($image, null, 85),
                default => imagejpeg($image, null, 88),
            };
        } finally {
            $sortie = (string) ob_get_clean();
            unset($image);
        }
        if ($sortie === '') {
            throw FichierRefuse::illisible();
        }

        return $sortie;
    }

    private function ecrirePng(\GdImage $image): void
    {
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagepng($image, null, 6);
    }

    private function controlerPdf(string $chemin): string
    {
        $brut = (string) file_get_contents($chemin);
        if (! str_starts_with($brut, '%PDF-')) {
            throw FichierRefuse::type();
        }
        foreach (self::PDF_ACTIFS as $marqueur) {
            if (preg_match('/'.preg_quote($marqueur, '/').'(?![A-Za-z])/', $brut) === 1) {
                throw FichierRefuse::contenuActif();
            }
        }

        return $brut;
    }
}
