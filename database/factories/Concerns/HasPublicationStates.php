<?php

namespace Database\Factories\Concerns;

use App\Publishing\PublicationStatus;

trait HasPublicationStates
{
    public function draft(): static
    {
        return $this->state(['status' => PublicationStatus::Draft]);
    }

    public function inReview(): static
    {
        return $this->state(['status' => PublicationStatus::InReview, 'submitted_at' => now()]);
    }

    public function published(?string $at = null): static
    {
        return $this->state(['status' => PublicationStatus::Published, 'published_at' => $at ?? now()]);
    }
}
