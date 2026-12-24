<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicArticleResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = parent::toArray($request);

        if ($this->resource->relationLoaded('author')) {
            $author = $this->resource->getRelation('author');
            $data['author'] = $author === null
                ? null
                : (new PublicArticleAuthorResource($author))->resolve($request);
        }

        return $data;
    }
}
