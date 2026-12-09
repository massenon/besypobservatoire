<?php

declare(strict_types=1);

namespace App\Livewire\Forms;

use App\Domain\Enums\Genre;
use App\Domain\Enums\SituationMatrimoniale;
use App\Domain\Enums\TrancheAge;
use App\Models\Victime;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Form;

/** Champs et règles du formulaire victime (SCR-VIC-02), validés étape par étape (1 identité, 2 contact et localisation). */
class VictimeForm extends Form
{
    private const NOM_REGEX = "/^[\p{L}][\p{L}\p{M}' \-]*$/u";

    #[Locked]
    public ?int $editeId = null;

    public string $prenom = '';

    public string $nom = '';

    public string $genre = 'non_precise';

    public string $dateNaissance = '';

    public string $trancheAge = 'non_precise';

    public string $situation = 'non_precise';

    public string $profession = '';

    public string $telephone = '';

    public string $email = '';

    public string $pays = 'Bénin';

    public string $ville = '';

    public string $region = '';

    public string $adresse = '';

    public string $repNom = '';

    public string $repLien = '';

    public string $repTelephone = '';

    public string $ctxScolarisation = '';

    public string $ctxFamille = '';

    public string $ctxAdulte = '';

    public string $orientation = '';

    public string $identite = '';

    /** @return array<string, mixed> */
    public function reglesEtape(int $etape): array
    {
        $identite = [
            'prenom' => ['required', 'string', 'min:2', 'max:100', 'regex:'.self::NOM_REGEX],
            'nom' => ['required', 'string', 'min:2', 'max:100', 'regex:'.self::NOM_REGEX],
            'genre' => ['required', Rule::enum(Genre::class)],
            'dateNaissance' => ['nullable', 'date_format:Y-m-d', 'before:tomorrow', 'after:1900-01-01'],
            'trancheAge' => ['required', Rule::enum(TrancheAge::class)],
            'situation' => ['required', Rule::enum(SituationMatrimoniale::class)],
            'profession' => ['nullable', 'string', 'max:120'],
        ];
        $contact = [
            'telephone' => ['nullable', 'regex:/^\+[1-9]\d{7,14}$/'],
            'email' => ['nullable', 'string', 'email:rfc', 'max:190'],
            'pays' => ['nullable', 'string', 'max:100'],
            'ville' => ['nullable', 'string', 'max:100'],
            'region' => ['nullable', 'string', 'max:100'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'repNom' => ['nullable', 'string', 'max:120'],
            'repLien' => ['nullable', 'string', 'max:80'],
            'repTelephone' => ['nullable', 'regex:/^\+[1-9]\d{7,14}$/'],
            'orientation' => ['nullable', 'string', 'max:100'],
            'identite' => ['nullable', 'string', 'max:100'],
            'ctxScolarisation' => ['nullable', 'string', 'max:150'],
            'ctxFamille' => ['nullable', 'string', 'max:255'],
            'ctxAdulte' => ['nullable', 'string', 'max:255'],
        ];

        return match ($etape) {
            1 => $identite,
            2 => $contact,
            default => $identite + $contact,
        };
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return [
            'telephone.regex' => 'Saisissez le numéro au format international, par exemple +22997000000.',
            'repTelephone.regex' => 'Saisissez le numéro au format international, par exemple +22997000000.',
            'dateNaissance.before' => 'La date de naissance doit être passée.',
            'dateNaissance.date_format' => 'Saisissez une date valide.',
            'prenom.regex' => 'Le prénom contient des caractères non autorisés.',
            'nom.regex' => 'Le nom contient des caractères non autorisés.',
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return [
            'prenom' => 'prénom', 'nom' => 'nom', 'genre' => 'genre', 'dateNaissance' => 'date de naissance', 'trancheAge' => 'tranche d\'âge',
            'situation' => 'situation matrimoniale', 'telephone' => 'téléphone', 'email' => 'adresse e-mail', 'repTelephone' => 'téléphone du représentant',
            'repNom' => 'nom du représentant', 'repLien' => 'lien avec la personne',
        ];
    }

    public function normaliser(): void
    {
        $this->telephone = $this->normaliserTelephone($this->telephone);
        $this->repTelephone = $this->normaliserTelephone($this->repTelephone);
        foreach (['prenom', 'nom', 'profession', 'ville', 'region', 'pays', 'adresse', 'repNom', 'repLien', 'orientation', 'identite', 'email', 'ctxScolarisation', 'ctxFamille', 'ctxAdulte'] as $champ) {
            $this->{$champ} = trim((string) preg_replace('/\s+/u', ' ', $this->{$champ}));
        }
    }

    /** Indicatif du Bénin par défaut si aucun indicatif n'est saisi ; espaces, points et tirets retirés. */
    public function normaliserTelephone(string $valeur): string
    {
        $v = (string) preg_replace('/[\s.\-()]/', '', $valeur);
        if ($v === '') {
            return '';
        }
        if (str_starts_with($v, '00')) {
            return '+'.substr($v, 2);
        }

        return str_starts_with($v, '+') ? $v : '+229'.$v;
    }

    /** Tranche d'âge qui sera retenue, pour avertir et adapter le formulaire avant l'envoi. */
    public function trancheRetenue(): TrancheAge
    {
        if ($this->dateNaissance !== '') {
            try {
                return Victime::trancheDepuis(CarbonImmutable::createFromFormat('Y-m-d', $this->dateNaissance) ?: null);
            } catch (\Throwable) {
                return TrancheAge::NonPrecise;
            }
        }

        return TrancheAge::tryFrom($this->trancheAge) ?? TrancheAge::NonPrecise;
    }

    public function remplirDepuis(Victime $victime): void
    {
        $this->editeId = $victime->id;
        $this->prenom = $victime->prenom;
        $this->nom = $victime->nom;
        $this->genre = $victime->genre->value;
        $this->dateNaissance = (string) $victime->date_naissance;
        $this->trancheAge = $victime->tranche_age->value;
        $this->situation = $victime->situation_matrimoniale->value;
        $this->profession = (string) $victime->profession;
        $this->telephone = (string) $victime->telephone;
        $this->email = (string) $victime->email;
        $this->pays = (string) $victime->pays;
        $this->ville = (string) $victime->ville;
        $this->region = (string) $victime->region;
        $this->adresse = (string) $victime->adresse;
        $rep = $victime->representant_legal ?? [];
        $this->repNom = (string) ($rep['nom'] ?? '');
        $this->repLien = (string) ($rep['lien'] ?? '');
        $this->repTelephone = (string) ($rep['telephone'] ?? '');
        $ctx = $victime->contexte_protection ?? [];
        $this->ctxScolarisation = (string) ($ctx['scolarisation'] ?? '');
        $this->ctxFamille = (string) ($ctx['famille'] ?? '');
        $this->ctxAdulte = (string) ($ctx['adulte_confiance'] ?? '');
        $this->orientation = (string) $victime->orientation_sexuelle;
        $this->identite = (string) $victime->identite_genre;
    }

    /**
     * Valeurs à enregistrer. Orientation et identité de genre seulement si la personne les a acceptées (case du consentement).
     *
     * @return array<string, mixed>
     */
    public function donnees(bool $sensibles): array
    {
        $ou = static fn (string $v): ?string => $v === '' ? null : $v;
        $representant = array_filter(['nom' => $this->repNom, 'lien' => $this->repLien, 'telephone' => $this->repTelephone], static fn (string $v): bool => $v !== '');

        // Contexte de protection : facultatif, chiffré, uniquement pour une personne mineure (PROPOSITION_MINEURS §5).
        $contexte = $this->trancheRetenue()->estMineur()
            ? array_filter(['scolarisation' => $this->ctxScolarisation, 'famille' => $this->ctxFamille, 'adulte_confiance' => $this->ctxAdulte], static fn (string $v): bool => $v !== '')
            : [];

        return [
            'prenom' => $this->prenom, 'nom' => $this->nom, 'genre' => $this->genre,
            'date_naissance' => $ou($this->dateNaissance), 'tranche_age' => $this->trancheAge, 'situation_matrimoniale' => $this->situation,
            'profession' => $ou($this->profession), 'telephone' => $ou($this->telephone), 'email' => $ou(mb_strtolower($this->email)),
            'pays' => $ou($this->pays), 'ville' => $ou($this->ville), 'region' => $ou($this->region), 'adresse' => $ou($this->adresse),
            'orientation_sexuelle' => $sensibles ? $ou($this->orientation) : null,
            'identite_genre' => $sensibles ? $ou($this->identite) : null,
            'representant_legal' => $representant === [] ? null : $representant,
            'contexte_protection' => $contexte === [] ? null : $contexte,
        ];
    }
}
