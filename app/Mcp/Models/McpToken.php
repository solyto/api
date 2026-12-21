<?php

namespace App\Mcp\Models;

use App\Api\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class McpToken extends Model
{
    protected $table = 'mcp_tokens';

    protected $fillable = [
        'user_id',
        'token_hash',
        'read_only',
        'expires_at',
        'last_used_at',
    ];

    protected $casts = [
        'read_only' => 'boolean',
        'expires_at' => 'datetime',
        'last_used_at' => 'datetime',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
