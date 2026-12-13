<?php

namespace Database\Factories;

use App\Forum\ReportStatus;
use App\Models\ForumPost;
use App\Models\ForumReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ForumReport>
 */
class ForumReportFactory extends Factory
{
    public function definition(): array
    {
        return [
            'post_id' => ForumPost::factory(),
            'reporter_id' => User::factory(),
            'reason' => fake()->sentence(),
            'status' => ReportStatus::Open,
        ];
    }
}
