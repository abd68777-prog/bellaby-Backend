<?php

namespace Database\Factories;

use App\Enums\UploadPurpose;
use App\Models\Upload;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Upload>
 */
class UploadFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'purpose' => UploadPurpose::TaskAttachment,
            'disk' => 'local',
            'path' => 'task_attachment/'.fake()->uuid().'.jpg',
            'name' => 'photo.jpg',
            'mime' => 'image/jpeg',
            'size_bytes' => 1000,
        ];
    }
}
