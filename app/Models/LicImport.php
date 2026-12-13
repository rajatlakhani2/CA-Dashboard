<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LicImport extends Model
{
    use \App\Models\Concerns\BelongsToOrganization;

    protected $fillable = ['source', 'ref', 'file_name', 'status', 'message', 'lic_bill_id'];
}
