<?php

namespace App\Enums;

enum AccessResult: string
{
    case Ok = 'ok';
    case UnknownToken = 'unknown_token';
    case Revoked = 'revoked';
    case Expired = 'expired';
    case IpDenied = 'ip_denied';
    case UnknownProject = 'unknown_project';
    case ProjectDenied = 'project_denied';
    case RateLimited = 'rate_limited';

    /** A local token on a project that does not allow local access. */
    case LocalDisabled = 'local_disabled';

    /** A local token used from an address that the project declared production. */
    case ProductionDenied = 'production_denied';

    /** A local token whose owner is deactivated, lost the project or lost the permission. */
    case OwnerDenied = 'owner_denied';
}
