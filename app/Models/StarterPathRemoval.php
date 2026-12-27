<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StarterPathRemoval extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'starter_path_item_id',
    ];
}
