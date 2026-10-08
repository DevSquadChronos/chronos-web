<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Models\UsbVolumeFile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin UsbVolumeFile
 */
class UsbVolumeFileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var UsbVolumeFile $file */
        $file = $this->resource;

        return [
            'id'          => $file->id,
            'parentPath'  => $file->parent_path,
            'name'        => $file->name,
            'isDirectory' => $file->is_directory,
            'sizeBytes'   => $file->size_bytes,
        ];
    }
}
