<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Enums\FormatExport;
use App\Models\Export;
use App\Services\Fichiers\FichiersPrives;
use App\Services\Journal\Journal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Téléchargement d'un export par URL SIGNÉE (middleware `signed`, durée courte) : réservé à son auteur (404 sinon), valable une seule
 * fois (le chemin est effacé AVANT l'envoi, le fichier est supprimé après), refusé une fois expiré. Aucun cache.
 */
final class ExportController extends Controller
{
    public function __invoke(Request $request, string $ulid): BinaryFileResponse
    {
        $user = $request->user();
        abort_if($user === null, 401);

        $export = Export::query()->where('ulid', $ulid)->where('user_id', $user->id)->whereNotNull('chemin')->first();
        abort_if($export === null || $export->expire_le === null || $export->expire_le->isPast(), 404);

        $disque = Storage::disk(FichiersPrives::DISQUE);
        $chemin = (string) $export->chemin;
        abort_unless($disque->exists($chemin), 404);

        // Usage unique : on retire le chemin avant l'envoi (un second appel simultané obtient 404).
        $pris = Export::query()->whereKey($export->id)->whereNotNull('chemin')->update(['chemin' => null, 'telecharge_le' => now()]);
        abort_if($pris === 0, 404);
        Journal::gestion('export', 'export.telecharge', $user, $export, ['rapport' => $export->rapport, 'format' => $export->format->value]);

        $nom = Str::slug(str_replace('.', '-', $export->rapport)).'-'.now()->format('Ymd').'.'.$export->format->value;
        $types = [FormatExport::Csv->value => 'text/csv; charset=UTF-8', FormatExport::Pdf->value => 'application/pdf', FormatExport::Xlsx->value => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'];

        return response()->download($disque->path($chemin), $nom, [
            'Content-Type' => $types[$export->format->value],
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ])->deleteFileAfterSend(true);
    }
}
