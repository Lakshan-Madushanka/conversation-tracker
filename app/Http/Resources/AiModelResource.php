<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\AiModel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One historical rate row as the admin screen shows it.
 *
 * @mixin AiModel
 */
final class AiModelResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'provider' => $this->provider,
            'model' => $this->model,
            'display_name' => $this->display_name,
            'input_rate' => $this->input_rate,
            'output_rate' => $this->output_rate,
            'cached_input_rate' => $this->cached_input_rate,
            'is_active' => $this->is_active,
            'effective_from' => $this->effective_from->toIso8601String(),
        ];
    }
}
