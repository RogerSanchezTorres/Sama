<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $fillable = [
        'tipo',
        'id',
        'category_id',
        'main_category_id',
        'subcategory_id',
        'subsubcategory_id',
        'minor_category_id',
        'sub_sub_subcategory_id',
        'sub_sub_sub_subcategory_id',
        'id_interno',
        'proveedor',
        'referencia',
        'marca',
        'codigo_barras',
        'stock',
        'nombre_es',
        'precio_es',
        'descripcion',
        'detalles',
        'detalles_lista',
        'precio_oferta_es',
        'precio_flash_es',
        'precio_flash_fecha_fin_es',
        'precio_coste',
        'publicado',
        'padre',
        'ubicacion',
        'unidades_compra_proveedor',
        'fecha_proxima_entrada_stock',
        'nombre_completo',
        'img',
    ];

    protected $casts = [
        'detalles_lista' => 'array',
        'precio_es' => 'decimal:2',
        'precio_oferta_es' => 'decimal:2',
        'precio_flash_es' => 'decimal:2',
        'precio_coste' => 'decimal:2',
    ];

    public function getImagesAttribute()
    {
        return json_decode($this->img, true) ?? [];
    }

    public function getImgAttribute($value)
    {
        if (is_array($value)) {
            return $value[0] ?? null;
        }

        if (is_string($value) && str_starts_with($value, '[')) {
            $decoded = json_decode($value, true);
            return is_array($decoded) && isset($decoded[0]) ? $decoded[0] : null;
        }

        return $value;
    }

    public function getDetallesListaAttribute($value)
    {
        return json_decode($value, true) ?? [];
    }

    public function detailsList()
    {
        return $this->detalles_lista ?? [];
    }

    public function mainCategory()
    {
        return $this->belongsTo(MainCategory::class, 'main_category_id');
    }

    public function comentarios()
    {
        return $this->hasMany(Comentario::class);
    }

    public function carts()
    {
        return $this->hasMany(Cart::class);
    }

    public function categories()
    {
        return $this->belongsToMany(Category::class);
    }

    public function subcategory()
    {
        return $this->belongsTo(Subcategory::class);
    }

    public function subsubcategory()
    {
        return $this->belongsTo(SubSubcategory::class, 'sub_subcategory_id');
    }

    public function images()
    {
        return $this->hasMany(Image::class, 'product_id');
    }

    public function minorCategory()
    {
        return $this->belongsTo(MinorCategory::class, 'minor_category_id');
    }

    public function marca()
    {
        return $this->belongsTo(Marca::class, 'marca_id');
    }

    public function apartado()
    {
        return $this->belongsTo(Apartado::class);
    }

    public function subsubsubcategory()
    {
        return $this->belongsTo(SubSubSubcategory::class);
    }

    public function subsubsubsubcategory()
    {
        return $this->belongsTo(SubSubSubSubcategory::class, 'subsubsubsubcategory_id');
    }

    /** Productos asociados a este producto, obligatorios o recomendados. */
    public function complements()
    {
        return $this->belongsToMany(
            self::class,
            'product_complements',
            'product_id',
            'complement_product_id'
        )->withPivot(['type', 'quantity'])->withTimestamps();
    }

    /** Complementos que deben añadirse automáticamente al carrito. */
    public function requiredComplements()
    {
        return $this->complements()->wherePivot('type', 'required');
    }

    /** Complementos que se muestran como sugerencias opcionales. */
    public function recommendedComplements()
    {
        return $this->complements()->wherePivot('type', 'recommended');
    }

    /** Productos que tienen este producto como complemento. */
    public function complementedBy()
    {
        return $this->belongsToMany(
            self::class,
            'product_complements',
            'complement_product_id',
            'product_id'
        )->withPivot(['type', 'quantity'])->withTimestamps();
    }
}
