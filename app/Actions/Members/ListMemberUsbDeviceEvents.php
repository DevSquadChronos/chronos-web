<?php

declare(strict_types = 1);

namespace App\Actions\Members;

use App\Http\Resources\UsbDeviceEventResource;
use App\Models\UsbDeviceEvent;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ListMemberUsbDeviceEvents
{
    public const int PER_PAGE = 15;

    /** @return LengthAwarePaginator<int, array<mixed>> */
    public function handle(User $member): LengthAwarePaginator
    {
        return UsbDeviceEvent::query()
            ->forMember($member)
            ->withCount('files')
            ->paginate(self::PER_PAGE, ['*'], 'usbPage')
            ->onEachSide(1)
            ->withQueryString()
            ->through(fn(UsbDeviceEvent $event) => new UsbDeviceEventResource($event)->resolve());
    }
}
