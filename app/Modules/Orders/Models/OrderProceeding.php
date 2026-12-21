<?php

namespace App\Modules\Orders\Models;

use Illuminate\Database\Eloquent\Model;

class OrderProceeding extends Model
{
    protected $table = 'legal_order_proceedings';

    protected $guarded = ['id'];
}
