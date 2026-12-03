<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServidoresPublico extends Model
{
    protected $table='servidores_publicos';

    protected $fillable = [
        'institucion_id',
        'acuse_id',
        'id_referencia_s3',
        'fecha',
        'expediente',
        'ente_publico_s3',
        'nombre',
        'primer_apellido',
        'segundo_apellido',
        'curp',
        'rfc',
        'sexo',
        'falta_cometida',
        'nombre_normatividad',
        'articulo',
        'fraccion',
        'fecha_resolucion',
        'fecha_notificacion',
        'fecha_resolucion_firme',
        'fecha_notificacion_firme',
        'inhabilitacion_anios',
        'inhabilitacion_meses',
        'inhabilitacion_dias',
        'inhabilitacion_inicio',
        'inhabilitacion_final',
        'tipo_falta',
        'es_inhabilitado',
        'estatus',
    ];

    protected $casts = [
        'fecha' => 'date',
        'fecha_resolucion' => 'date',
        'fecha_notificacion' => 'date',
        'fecha_resolucion_firme' => 'date',
        'fecha_notificacion_firme' => 'date',
        'inhabilitacion_inicio' => 'date',
        'inhabilitacion_final' => 'date',
        'estatus' => 'boolean',
    ];

    public function sanciones(){
           return $this->hasMany(SancionesServidor::class,'servidor_publico_id','id');
    }

    public function institucion(){
           return $this->belongsTo(Institucion::class,'institucion_id','id');
    }

    public function acuse(){
           return $this->belongsTo(Acuse::class,'acuse_id','id');
    }
}
