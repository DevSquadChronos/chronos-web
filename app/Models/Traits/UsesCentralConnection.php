<?php

declare(strict_types = 1);

namespace App\Models\Traits;

/**
 * Pins a model to the central database connection.
 *
 * Once tenancy is initialized (see `InitializeTenancyByPath` on the tenant route
 * group), stancl/tenancy points Laravel's *default* connection at the current
 * tenant's database. Models that live in the central database must therefore say
 * so explicitly, otherwise fresh queries built during a tenant request — such as
 * the ones Laravel's session guard runs to retrieve the authenticated user — would
 * be sent to the tenant database, where those tables do not exist.
 *
 * This sets the `$connection` property (via Eloquent's `initializeTraits()` hook)
 * rather than only overriding `getConnectionName()`, as stancl's own
 * `CentralConnection` trait does. Both approaches make `getConnectionName()` report
 * the central connection, so both satisfy `newRelatedInstance()`, which reads the
 * accessor; setting the property is simply the more faithful state — the model
 * behaves exactly like one that was hydrated from a central query, and anything
 * reading `$connection` directly sees the right value too.
 */
trait UsesCentralConnection
{
    public function initializeUsesCentralConnection(): void
    {
        $this->setConnection(config('tenancy.database.central_connection'));
    }
}
