<?php

declare(strict_types = 1);

namespace App\Actions\Members;

use App\Http\Resources\UsbVolumeFileResource;
use App\Models\UsbDeviceEvent;
use App\Models\UsbVolumeFile;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class ListUsbVolumeFiles
{
    public const int PER_PAGE = 50;

    /** @return LengthAwarePaginator<int, array<mixed>> */
    public function handle(User $member, int $usbDeviceEventId, ?string $search): LengthAwarePaginator
    {
        $event = UsbDeviceEvent::query()->forMember($member)->findOrFail($usbDeviceEventId);

        return $event->files()
            ->when($search, function (Builder $query, string $search): void {
                $term = '%' . addcslashes($search, '%_\\') . '%';

                $query->whereAny(['name', 'parent_path'], 'like', $term);
            })
            ->orderBy('parent_path')
            ->orderBy('name')
            ->paginate(self::PER_PAGE, ['*'], 'filesPage')
            ->withQueryString()
            ->through(fn(UsbVolumeFile $file) => new UsbVolumeFileResource($file)->resolve());
    }
}
