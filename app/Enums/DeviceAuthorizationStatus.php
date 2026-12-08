<?php

namespace App\Enums;

enum DeviceAuthorizationStatus: string
{
    /** The machine started a login and waits for a developer to approve it in the browser. */
    case Pending = 'pending';

    /** A developer approved it. The next poll of the machine turns it into a session. */
    case Approved = 'approved';

    /** A developer refused it. */
    case Denied = 'denied';

    /** The machine collected its session. A device code works once. */
    case Consumed = 'consumed';
}
