<?php

declare(strict_types=1);

namespace App\Livewire\Forms;

use App\Domain\Enums\Genre;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Form;

/** Champs et règles de création / modification d'un pair par un administrateur (SCR-PAI-02). Identifiant d'édition verrouillé. */
class PairForm extends Form
{
    private const NOM_REGEX = "/^[\p{L}][\p{L}\p{M}' \-]*$/u";

    #[Locked]
    public ?int $editeId = null;

    public string $prenom = '';

    public string $nom = '';

    public string $email = '';

    public string $telephone = '';

    public string $genre = 'non_precise';

    public string $ville = '';

    public string $pays = 'Bénin';

    public string $adresse = '';

    /** @return array<string, mixed> */
    protected function rules(): array
    {
        return [
            'prenom' => ['required', 'string', 'min:2', 'max:80', 'regex:'.self::NOM_REGEX],
            'nom' => ['required', 'string', 'min:2', 'max:80', 'regex:'.self::NOM_REGEX],
            'email' => ['required', 'string', 'email:rfc', 'max:190', Rule::unique('users', 'email')->ignore($this->editeId)],
            'telephone' => ['nullable', 'regex:/^\+[1-9]\d{7,14}$/', Rule::unique('users', 'telephone')->ignore($this->editeId)],
            'genre' => ['required', Rule::enum(Genre::class)],
            'ville' => ['required', 'string', 'min:2', 'max:100'],
            'pays' => ['required', 'string', 'min:2', 'max:100'],
            'adresse' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return [
            'email.unique' => 'Cette adresse e-mail est déjà utilisée.',
            'telephone.unique' => 'Ce numéro est déjà utilisé.',
            'telephone.regex' => 'Saisissez le numéro au format international, par exemple +22997000000.',
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return ['prenom' => 'prénom', 'nom' => 'nom', 'email' => 'adresse e-mail', 'telephone' => 'téléphone', 'genre' => 'sexe', 'ville' => 'ville', 'pays' => 'pays', 'adresse' => 'adresse'];
    }

    /** @return array{prenom: string, nom: string, email: string, telephone: ?string, genre: string, ville: string, pays: string, adresse: ?string} */
    public function valider(): array
    {
        $this->telephone = (string) preg_replace('/[\s.\-()]/', '', $this->telephone);
        $this->email = mb_strtolower(trim($this->email));

        /** @var array{prenom: string, nom: string, email: string, telephone: ?string, genre: string, ville: string, pays: string, adresse: ?string} $donnees */
        $donnees = $this->validate();
        $donnees['telephone'] = $donnees['telephone'] === '' ? null : $donnees['telephone'];

        return $donnees;
    }
}
