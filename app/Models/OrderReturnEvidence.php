<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderReturnEvidence extends Model
{
    /** @var list<string> */
    protected $fillable = ['order_return_id', 'path', 'original_name', 'mime_type', 'size'];

    public function orderReturn(): BelongsTo
    {
        return $this->belongsTo(OrderReturn::class);
    }
}
