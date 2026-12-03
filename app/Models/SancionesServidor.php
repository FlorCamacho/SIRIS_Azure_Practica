<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SancionesServidor extends Model
{
	protected $table='sanciones_servidores';

    protected $fillable = [
        'servidor_publico_id',
        'nombre',
        'tipo_falta',
    ];

    public function servidorpublico(){
           return $this->belongsTo(ServidoresPublico::class,'servidor_publico_id','id');
    }
}
