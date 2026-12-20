<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TaskResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'parent_id' => $this->parent_id,
            'title' => $this->title,
            'duration_minutes' => $this->duration_minutes,
            'deadline_type' => $this->deadline_type,
            'rating' => $this->rating,
            'status' => $this->status,
            'needs_breakdown' => $this->needs_breakdown,
            'last_done_at' => $this->last_done_at?->toIso8601String(),
            // AI アシスタント（MCP）から作ったものは mcp
            'created_via' => $this->created_via ?? 'app',
            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }
}
