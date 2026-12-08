<?php

declare(strict_types = 1);

use App\Http\Middleware\InitializeTenancyFromRouteOrganization;
use App\Models\GoogleCalendarConnection;
use App\Models\McpOAuthConnection;
use App\Models\MemberPreference;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Permission;
use App\Models\PlatformSetting;
use App\Models\SigningKey;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Database\Concerns\BelongsToPrimaryModel;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;
use Stancl\Tenancy\Middleware\InitializeTenancyByPath;

/**
 * Models that are not organization data. OrganizationUser is the one named
 * exception: memberships are read across organizations and always filtered
 * explicitly.
 *
 * @var array<int, class-string<Model>>
 */
const UNSCOPED_MODELS = [
    Organization::class,
    User::class,
    Permission::class,
    OrganizationUser::class,
    SigningKey::class,
    GoogleCalendarConnection::class,
    McpOAuthConnection::class,
    MemberPreference::class,
    PlatformSetting::class,
];

/** @return array<int, class-string<Model>> */
function applicationModels(): array
{
    return collect(glob(app_path('Models/*.php')))
        ->map(fn(string $path) => 'App\\Models\\' . basename($path, '.php'))
        ->filter(fn(string $class) => is_subclass_of($class, Model::class))
        ->values()
        ->all();
}

test('every organization data model is scoped to the current organization', function (): void {
    $unscoped = collect(applicationModels())
        ->reject(fn(string $class) => in_array($class, UNSCOPED_MODELS, true))
        ->reject(function (string $class) {
            $traits = class_uses_recursive($class);

            return isset($traits[BelongsToTenant::class]) || isset($traits[BelongsToPrimaryModel::class]);
        })
        ->values()
        ->all();

    expect($unscoped)->toBeEmpty();
});

test('no model lets organization_id be mass assigned', function (): void {
    $assignable = collect(applicationModels())
        ->filter(fn(string $class) => in_array('organization_id', new $class()->getFillable(), true))
        ->filter(fn(string $class) => new $class()->isFillable('organization_id'))
        ->values()
        ->all();

    expect($assignable)->toBeEmpty();
});

test('every route that takes an organization initializes tenancy', function (): void {
    $tenancyMiddleware = [InitializeTenancyByPath::class, InitializeTenancyFromRouteOrganization::class];

    $organizationRoutes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn(RoutingRoute $route) => in_array('organization', $route->parameterNames(), true));

    expect($organizationRoutes->count())->toBeGreaterThan(60);

    $uninitialized = $organizationRoutes
        ->reject(fn(RoutingRoute $route) => array_intersect($tenancyMiddleware, $route->gatherMiddleware()) !== [])
        ->map(fn(RoutingRoute $route) => $route->uri())
        ->values()
        ->all();

    expect($uninitialized)->toBeEmpty();
});
