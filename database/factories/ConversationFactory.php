<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Enums\TypeConversation;
use App\Models\Conversation;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Conversation> */
class ConversationFactory extends Factory
{
    protected $model = Conversation::class;

    public function definition(): array
    {
        return ['type' => TypeConversation::Interne, 'sujet' => 'Échange interne de test'];
    }

    public function archive(): static
    {
        return $this->state(fn () => ['type' => TypeConversation::ArchiveVictime, 'sujet' => null]);
    }
}
