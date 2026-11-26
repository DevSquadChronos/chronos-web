<?php

declare(strict_types = 1);

namespace App\Models;

use Database\Factories\McpOAuthConnectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Laravel\Passport\Client;

/**
 * The organization an AI assistant's OAuth connection works in. It is set the
 * first time the assistant calls the MCP server of an organization, and from
 * then on the connection only works there. It belongs to the person, not to
 * an organization, so it is read across organizations and not tenant scoped.
 *
 * @property int $id
 * @property int $user_id
 * @property string $client_id
 * @property int $organization_id
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
#[Fillable([
    'user_id',
    'client_id',
])]
class McpOAuthConnection extends Model
{
    /** @use HasFactory<McpOAuthConnectionFactory> */
    use HasFactory;

    protected $table = 'mcp_oauth_connections';

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
