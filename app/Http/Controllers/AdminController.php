<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Role;
use App\Models\User;
use App\Models\Product;
use App\Models\MainCategory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Pagination\Paginator;
use App\Models\Category;
use App\Models\Subcategory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use App\Models\SubSubcategory;
use App\Models\Proveedor;
use App\Models\UploadedFile;
use App\Models\Invoice;
use App\Models\SubSubSubcategory;
use App\Models\SubSubSubSubcategory;
use App\Models\Setting;

class AdminController extends Controller
{
    public function viewUsers()
    {
        $users = User::all();
        $users = User::paginate(25);
        Paginator::useBootstrapThree(false);
        return view('admin.view-users', compact('users'));
    }

    public function searchUsers(Request $request)
    {
        $search = $request->input('search');


        $users = User::where('name', 'LIKE', "%$search%")
            ->orWhere('surname', 'LIKE', "%$search%")
            ->orWhere('email', 'LIKE', "%$search%")
            ->orWhere('phoneNumber', 'LIKE', "%$search%")
            ->paginate(25);
        Paginator::useBootstrapThree(false);

        return view('admin.view-users', compact('users'));
    }

    public function editUserForm($user)
    {
        $user = User::findOrFail($user);
        return view('admin.edit-users', compact('user'));
    }

    public function updateUser(Request $request, $user)
    {
        $validated = $request->validate([
            'name' => 'string',
            'surname' => 'string',
            'email' => 'email',
            'phoneNumber' => 'nullable|string',
            'role' => 'in:admin,profesional,particular',
        ]);

        $user = User::findOrFail($user);
        $role_id = 3;
        if ($validated['role'] === 'admin') {
            $role_id = 1;
        } elseif ($validated['role'] === 'profesional') {
            $role_id = 2;
        }
        $user->update([
            'name' => $validated['name'],
            'surname' => $validated['surname'],
            'email' => $validated['email'],
            'phoneNumber' => $validated['phoneNumber'],
            'role_id' => $role_id,
        ]);

        return redirect()->route('admin-view-users')->with('success', 'La información del usuario ha sido actualizada exitosamente.');
    }

    public function createUserForm()
    {
        return view('admin.add-users');
    }

    public function storeUser(Request $request)
    {
        $validatedData = $request->validate([
            'name' => 'required|string|max:255',
            'surname' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8|confirmed',
            'phoneNumber' => 'nullable|string',
            'role_id' => 'required|in:1,2,3',
        ]);

        $user = new User([
            'name' => $validatedData['name'],
            'surname' => $validatedData['surname'],
            'email' => $validatedData['email'],
            'password' => Hash::make($validatedData['password']),
            'phoneNumber' => $validatedData['phoneNumber'],
            'role_id' => $validatedData['role_id'],
        ]);

        $user->save();

        return redirect()->route('admin-view-users')->with('success', 'Usuario creado correctamente.');
    }

    public function deleteUser($user)
    {
        $user = User::findOrFail($user);
        $user->delete();

        return redirect()->route('admin-view-users')->with('success', 'El usuario ha sido eliminado exitosamente.');
    }

    public function createProduct()
    {
        $mainCategories = MainCategory::all();
        $categories = Category::all();
        $subcategories = Subcategory::all();
        $subsubcategories = SubSubcategory::all();

        return view('admin.add-product', compact('mainCategories', 'categories', 'subcategories', 'subsubcategories'));
    }

    public function storeProduct(Request $request)
    {
        $request->validate([
            'nombre_es' => 'required|max:255',
            'precio_es' => 'required|numeric',
            'precio_oferta_es' => 'nullable|numeric',
            'proveedor' => 'max:255',
            'referencia' => 'max:255',
            'marca' => 'required|max:255',
            'img.*' => 'required|image|mimes:jpeg,png,jpg,gif',
            'pdf' => 'nullable|mimes:pdf|max:10000',
            'main_category_id' => 'required|exists:main_categories,id',
            'category_id' => 'required|exists:categories,id',
            'subcategory_id' => 'nullable|exists:subcategories,id',
        ]);

        $imagenes = [];
        if ($request->hasFile('img')) {
            foreach ($request->file('img') as $imgFile) {
                $path = $imgFile->store('public/img');
                $imagenes[] = Storage::url($path);
            }
        }

        $pdfNombre = $request->file('pdf')
            ? $request->file('pdf')->store('pdf', 'public')
            : null;

        DB::beginTransaction();
        try {
            $producto = new Product();
            $producto->nombre_es = $request->input('nombre_es');
            $producto->precio_es = $request->input('precio_es');
            $producto->precio_oferta_es = $request->input('precio_oferta_es');
            $producto->proveedor = $request->input('proveedor');
            $producto->referencia = $request->input('referencia');
            $producto->marca = $request->input('marca');
            $producto->img = json_encode($imagenes); // 👈 ahora guarda un array JSON
            $producto->pdf = $pdfNombre;
            $producto->main_category_id = $request->input('main_category_id');
            $producto->category_id = $request->input('category_id');
            $producto->subcategory_id = $request->input('subcategory_id');

            $producto->save();

            DB::commit();
            return redirect()->route('admin-agregar-producto')
                ->with('success', 'Producto agregado correctamente');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Error al agregar el producto');
        }
    }


    public function viewProducts()
    {
        $admins = Role::where('role', 'admin')->first()->users;
        $products = Product::with('mainCategory')->paginate(25);
        Paginator::useBootstrapThree(false);
        return view('admin.view-products', compact('admins', 'products'));
    }


    public function searchProducts(Request $request)
    {
        $search = $request->input('search');

        $products = Product::where('nombre_es', 'LIKE', "%$search%")
            ->orWhere('precio_es', 'LIKE', "%$search%")
            ->orWhere('proveedor', 'LIKE', "%$search%")
            ->orWhere('marca', 'LIKE', "%$search%")
            ->orWhereHas('mainCategory', function ($query) use ($search) {
                $query->where('nombre', 'LIKE', "%$search%");
            })
            ->paginate(25);
        Paginator::useBootstrapThree(false);

        return view('admin.view-products', compact('products'));
    }

    public function bulkDelete(Request $request)
    {
        if ($request->has('product_ids')) {
            Product::whereIn('id', $request->input('product_ids'))->delete();

            $currentPage = $request->input('page', 1);

            return redirect()->route('admin-view-products', ['page' => $currentPage])
                ->with('success', 'Productos eliminados exitosamente.');
        }

        return redirect()->route('admin-view-products')->with('error', 'No se seleccionó ningún producto.');
    }



    public function editProductsForm($id)
    {
        $product = Product::with('complements')->findOrFail($id);
        $mainCategories = MainCategory::all();
        $categories = Category::all();
        $subcategories = Subcategory::all();
        $subsubcategories = SubSubCategory::all();
        $proveedores = Proveedor::all();
        $subsubsubcategories = SubSubSubcategory::all();
        $subsubsubsubcategories = SubSubSubSubcategory::all();

        return view('admin.edit-products', compact('product', 'mainCategories', 'categories', 'subcategories', 'subsubcategories', 'proveedores', 'subsubsubcategories', 'subsubsubsubcategories'));
    }

    /** Búsqueda limitada para no cargar todo el catálogo en el formulario de edición. */
    public function searchComplementProducts(Request $request)
    {
        $validated = $request->validate([
            'q' => 'nullable|string|max:255',
            'exclude_id' => 'required|integer|exists:products,id',
        ]);

        $search = trim($validated['q'] ?? '');

        if (mb_strlen($search) < 2) {
            return response()->json([]);
        }

        $products = Product::query()
            ->select('id', 'nombre_es', 'referencia')
            ->where('id', '!=', $validated['exclude_id'])
            ->where(function ($query) use ($search) {
                $query->where('nombre_es', 'LIKE', '%' . $search . '%')
                    ->orWhere('referencia', 'LIKE', '%' . $search . '%');
            })
            ->orderBy('nombre_es')
            ->limit(25)
            ->get();

        return response()->json($products);
    }


    public function updateProducts(Request $request, $id)
    {
        $validated = $request->validate([
            'nombre_es' => 'required|max:255',
            'precio_es' => 'required|numeric',
            'precio_oferta_es' => 'nullable|numeric',
            'proveedor' => 'max:255',
            'referencia' => 'max:255',
            'marca' => 'nullable|max:255',
            'img' => 'nullable|array',
            'img.*' => 'nullable|image|mimes:jpeg,jpg,png,gif,webp|max:2048',
            'delete_images' => 'nullable|array',
            'delete_images.*' => 'integer|min:0',
            'pdf' => 'nullable|mimes:pdf|max:10000',
            'delete_pdf' => 'nullable|boolean',
            'main_category_id' => 'required|exists:main_categories,id',
            'category_id' => 'nullable|exists:categories,id',
            'subcategory_id' => 'nullable|exists:subcategories,id',
            'subsubcategory_id' => 'nullable|exists:sub_subcategories,id',
            'sub_sub_subcategory_id' => 'nullable|exists:sub_sub_subcategories,id',
            'sub_sub_sub_subcategory_id' => 'nullable|exists:sub_sub_sub_subcategories,id',
            'descripcion' => 'nullable|string|max:5000',
            'detalles_lista' => 'nullable|array',
            'detalles_lista.*' => 'nullable|string|max:5000',
            'proveedor_logo' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'delete_proveedor_logo' => 'nullable|boolean',
            'stock' => 'required|integer|min:0',
            'complements' => 'nullable|array',
            'complements.*.type' => 'required|in:required,recommended',
            'complements.*.quantity' => 'required|integer|min:1|max:10000',
        ]);

        $product = Product::findOrFail($id);

        // Validar las asociaciones antes de modificar el producto.
        $complementInput = $validated['complements'] ?? [];
        $complementIds = array_map('intval', array_keys($complementInput));

        if (in_array((int) $id, $complementIds, true)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'complements' => 'Un producto no puede ser complemento de sí mismo.'
            ]);
        }

        if (!empty($complementIds) && Product::whereIn('id', $complementIds)->count() !== count($complementIds)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'complements' => 'Uno de los productos complementarios seleccionados no existe.'
            ]);
        }

        $complementSync = [];
        foreach ($complementInput as $complementId => $data) {
            $complementId = (int) $complementId;

            if ($data['type'] === 'required'
                && $this->hasRequiredComplementPath($complementId, (int) $id)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'complements' => 'Esta asociación crearía una relación circular de productos obligatorios.'
                ]);
            }

            $complementSync[$complementId] = [
                'type' => $data['type'],
                'quantity' => (int) $data['quantity'],
            ];
        }


        // Guardar los campos principales
        $product->fill([
            'nombre_es' => $validated['nombre_es'],
            'precio_es' => $validated['precio_es'] = round((float)$validated['precio_es'], 2),
            'precio_oferta_es' => isset($validated['precio_oferta_es']) ? round((float)$validated['precio_oferta_es'], 2) : null,
            'proveedor' => $validated['proveedor'] ?? null,
            'referencia' => $validated['referencia'] ?? null,
            'marca' => $validated['marca'] ?? null,
            'main_category_id' => $validated['main_category_id'],
            'category_id' => $validated['category_id'] ?? null,
            'subcategory_id' => $validated['subcategory_id'] ?? null,
            'subsubcategory_id' => $validated['subsubcategory_id'] ?? null,
            'sub_sub_subcategory_id' => $validated['sub_sub_subcategory_id'] ?? null,
            'sub_sub_sub_subcategory_id' => $validated['sub_sub_sub_subcategory_id'] ?? null, // ⭐ GUARDADO NIVEL 5

            'descripcion' => $validated['descripcion'] ?? null,
            'detalles_lista' => isset($validated['detalles_lista'])
                ? json_encode($validated['detalles_lista'])
                : json_encode([]),
            'stock' => $validated['stock'],
        ]);

        // --------------------------
        // IMÁGENES DEL PRODUCTO
        // --------------------------

        // Solo tocar las imágenes cuando el usuario las modifica
        $deleteIndexes = $request->input('delete_images', []);

        $hasImageChanges = $request->hasFile('img')
            || !empty($deleteIndexes);

        if ($hasImageChanges) {

            // Leer el valor original de la base de datos, sin accessor
            $rawImages = $product->getRawOriginal('img');
            $existingImages = json_decode($rawImages, true);

            // Compatibilidad con productos antiguos de una sola imagen
            if (!is_array($existingImages)) {
                $existingImages = !empty($rawImages)
                    ? [$rawImages]
                    : [];
            }

            // Eliminar las imágenes seleccionadas
            foreach ($deleteIndexes as $index) {
                $index = (int) $index;

                if (array_key_exists($index, $existingImages)) {
                    $imagePath = $existingImages[$index];
                    $fullPath = public_path($imagePath);

                    if (is_file($fullPath)) {
                        @unlink($fullPath);
                    }

                    unset($existingImages[$index]);
                }
            }

            $existingImages = array_values($existingImages);

            // Añadir todas las imágenes nuevas
            if ($request->hasFile('img')) {
                foreach ($request->file('img') as $imgFile) {
                    if ($imgFile && $imgFile->isValid()) {
                        $path = $imgFile->store('img', 'public');

                        $existingImages[] = 'storage/' . $path;
                    }
                }
            }

            // Guardar la lista actualizada
            $product->img = json_encode(
                array_values($existingImages),
                JSON_UNESCAPED_SLASHES
            );
        }

        // --------------------------
        // 🔹 PDF
        // --------------------------
        if ($request->boolean('delete_pdf') && $product->pdf) {
            Storage::delete($product->pdf);
            $product->pdf = null;
        }

        if ($request->hasFile('pdf')) {
            if ($product->pdf) Storage::delete($product->pdf);
            $product->pdf = $request->file('pdf')->store('pdfs', 'public');
        }

        // --------------------------
        // 🔹 LOGO PROVEEDOR
        // --------------------------
        if ($request->hasFile('proveedor_logo')) {
            if ($product->proveedor_logo_path) Storage::delete($product->proveedor_logo_path);
            $logoPath = $request->file('proveedor_logo')->store('public/proveedores');
            $product->proveedor_logo_path = Storage::url($logoPath);
        }

        if ($request->boolean('delete_proveedor_logo') && $product->proveedor_logo_path) {
            Storage::delete($product->proveedor_logo_path);
            $product->proveedor_logo_path = null;
        }

        // Guardamos el producto y sus asociaciones complementarias.
        $product->save();

        // El campo oculto permite distinguir entre un formulario antiguo y
        // uno en el que el administrador ha dejado intencionadamente la lista vacía.
        if ($request->boolean('complements_present')) {
            $product->complements()->sync($complementSync);
        }

        return redirect()->route('admin-view-products')->with('success', 'Producto actualizado exitosamente');
    }

    public function updateProductImages(Request $request, $id)
    {
        $request->validate([
            'img' => 'nullable|array',
            'img.*' => 'nullable|image|mimes:jpeg,jpg,png,gif,webp|max:2048',
            'delete_images' => 'nullable|array',
            'delete_images.*' => 'integer|min:0',
        ]);

        $product = Product::findOrFail($id);

        // Recuperar imágenes guardadas
        $rawImages = $product->getRawOriginal('img');
        $images = json_decode($rawImages, true);

        // Compatibilidad con productos antiguos de una sola imagen
        if (!is_array($images)) {
            $images = !empty($rawImages) ? [$rawImages] : [];
        }

        // Eliminar las imágenes seleccionadas
        foreach ($request->input('delete_images', []) as $index) {
            $index = (int) $index;

            if (array_key_exists($index, $images)) {
                $imagePath = $images[$index];
                $fullPath = public_path($imagePath);

                if (is_file($fullPath)) {
                    @unlink($fullPath);
                }

                unset($images[$index]);
            }
        }

        $images = array_values($images);

        // Añadir todas las imágenes nuevas
        if ($request->hasFile('img')) {
            foreach ($request->file('img') as $file) {
                if ($file && $file->isValid()) {
                    $path = $file->store('img', 'public');

                    $images[] = 'storage/' . $path;
                }
            }
        }

        // Guardar únicamente las imágenes del producto
        $product->img = json_encode(
            array_values($images),
            JSON_UNESCAPED_SLASHES
        );

        $product->save();

        return response()->json([
            'message' => 'Imágenes actualizadas correctamente.',
            'count' => count($images),
        ]);
    }

    public function deleteProduct($id)
    {
        $product = Product::find($id);

        if (!$product) {
            return redirect()->back()->with('error', 'Producto no encontrado.');
        }

        // Elimina PDF si existe
        if ($product->pdf && file_exists(public_path('storage/' . $product->pdf))) {
            unlink(public_path('storage/' . $product->pdf));
        }

        // Elimina imagen si existe
        if ($product->img && file_exists(public_path('storage/' . $product->img))) {
            unlink(public_path('storage/' . $product->img));
        }

        // Elimina de la BD
        $product->delete();

        return redirect()->back()->with('success', 'Producto eliminado correctamente.');
    }



    public function deleteProductPdf($id)
    {
        $product = Product::findOrFail($id);

        if ($product->pdf) {
            Storage::delete($product->pdf); // Elimina el archivo del almacenamiento
            $product->pdf = null;
            $product->save();
        }

        return response()->json(['success' => true]);
    }

    public function showUserManagement()
    {
        $users = User::where('status', 'pending')->get();
        return view('admin.pending-users', compact('users'));
    }

    public function approveUser(Request $request, User $user)
    {
        $request->validate([
            'role' => 'required|in:admin,profesional,particular',
        ]);

        $roles = [
            'admin' => 1,
            'profesional' => 2,
            'particular' => 3,
        ];

        $roleId = $roles[$request->input('role')];
        $user->role_id = $roleId;
        $user->status = 'approved';
        $user->save();

        return redirect()->route('admin.pending-users')->with('success', 'Usuario aprobado y rol actualizado exitosamente');
    }

    public function createMainCategory()
    {
        return view('admin.create-maincategory');
    }

    public function storeMainCategory(Request $request)
    {
        $request->validate([
            'nombre' => 'required|string|max:255',
            'slug' => 'required|string|max:255|unique:main_categories,slug',
        ]);

        MainCategory::create([
            'nombre' => $request->nombre,
            'slug' => $request->slug,
        ]);

        return redirect()->route('admin-create-maincategory')->with('success', 'Maincategory creada correctamente');
    }


    public function createCategory()
    {
        $mainCategories = MainCategory::all();
        return view('admin.create_category', compact('mainCategories'));
    }

    public function storeCategory(Request $request)
    {
        // Validar los datos del formulario
        $request->validate([
            'nombre' => 'required|string|max:255',
            'slug' => 'required|string|max:255|unique:categories,slug',
            'main_category_id' => 'required|exists:main_categories,id',
        ]);

        // Crear la nueva categoría
        Category::create([
            'nombre' => $request->nombre,
            'slug' => $request->slug,
            'main_category_id' => $request->main_category_id,
        ]);

        // Redirigir a la página de administrador o a una página de confirmación
        return redirect()->route('admin.create_category');
    }



    public function createSubcategories()
    {
        $mainCategories = MainCategory::all();
        $categories = Category::all();
        return view('admin.create-subcategories', compact('mainCategories', 'categories'));
    }

    public function storeSubcategories(Request $request)
    {
        // Validación de datos
        $request->validate([
            'nombre' => 'required|string|max:255',
            'slug' => 'required|string|max:255|unique:categories,slug',
            'category_id' => 'required|exists:categories,id',
            'main_category_id' => 'required|exists:main_categories,id',
        ]);

        // Crear la nueva subcategoría
        Subcategory::create([
            'nombre' => $request->nombre,
            'slug' => $request->slug,
            'category_id' => $request->category_id,
            'main_category_id' => $request->main_category_id,
        ]);

        // Redireccionar con un mensaje de éxito
        return redirect()->route('admin.create-subcategories')->with('success', 'Subcategoría creada exitosamente.');
    }

    public function createSubSubcategory()
    {
        $mainCategories = MainCategory::all();
        $categories = Category::all();
        $subcategories = Subcategory::all();
        return view('admin.create_subsubcategory', compact('mainCategories', 'categories', 'subcategories'));
    }

    public function storeSubSubcategory(Request $request)
    {
        $request->validate([
            'nombre' => 'required|string|max:255',
            'slug' => 'required|string|max:255|unique:sub_subcategories,slug',
            'category_id' => 'required|exists:categories,id',
            'main_category_id' => 'required|exists:main_categories,id',
            'subcategory_id' => 'required|exists:subcategories,id',
        ]);

        SubSubcategory::create([
            'nombre' => $request->nombre,
            'slug' => $request->slug,
            'category_id' => $request->category_id,
            'main_category_id' => $request->main_category_id,
            'subcategory_id' => $request->subcategory_id,
        ]);

        return redirect()->route('admin.createSubSubcategory')->with('success', 'SubSubcategoría creada correctamente');
    }

    public function showUploadForm()
    {
        // Obtiene solo los usuarios que NO son administradores para el select
        $users = User::where('role_id', '!=', 1)->get();

        // Obtiene solo los usuarios que tienen archivos o facturas para la tabla
        $usersWithFilesOrInvoices = User::whereHas('files')->orWhereHas('invoices')
            ->with(['files', 'invoices'])
            ->get();

        return view('admin.upload-content', compact('users', 'usersWithFilesOrInvoices'));
    }




    public function uploadContent(Request $request)
    {
        $request->validate([
            'user_id' => 'required|exists:users,id',
            'file' => 'required|file|max:10240', // Máx 10MB
        ]);

        $file = $request->file('file');
        $filePath = $file->store('uploads', 'public');

        UploadedFile::create([
            'user_id' => $request->user_id,
            'file_name' => $file->getClientOriginalName(),
            'file_path' => $filePath,
        ]);

        return redirect()->route('admin.upload')->with('success', 'Archivo subido correctamente.');
    }


    public function uploadInvoice(Request $request)
    {
        $request->validate([
            'user_id' => 'required|exists:users,id',
            'file' => 'required|file|max:10240', // Máx 10MB
        ]);

        $file = $request->file('file');
        $filePath = $file->store('invoices', 'public');

        Invoice::create([
            'user_id' => $request->user_id,
            'file_name' => $file->getClientOriginalName(),
            'file_path' => $filePath,
        ]);

        return redirect()->route('admin.upload')->with('success', 'Factura subida correctamente.');
    }

    public function deleteFile($id)
    {
        $file = UploadedFile::find($id);

        if ($file) {
            Storage::disk('public')->delete($file->file_path); // Eliminar archivo del almacenamiento
            $file->delete(); // Eliminar registro de la base de datos
        }

        return redirect()->route('admin.upload')->with('success', 'Archivo eliminado correctamente.');
    }

    public function deleteInvoice($id)
    {
        $invoice = Invoice::find($id);

        if ($invoice) {
            Storage::disk('public')->delete($invoice->file_path); // Eliminar factura del almacenamiento
            $invoice->delete(); // Eliminar registro de la base de datos
        }

        return redirect()->route('admin.upload')->with('success', 'Factura eliminada correctamente.');
    }

    public function createSubSubSubcategory()
    {
        $mainCategories = MainCategory::all();
        $categories = Category::all();
        $subcategories = Subcategory::all();
        $subsubcategories = SubSubcategory::all();

        return view('admin.create_subsubsubcategory', compact('mainCategories', 'categories', 'subcategories', 'subsubcategories'));
    }

    public function storeSubSubSubcategory(Request $request)
    {
        $request->validate([
            'nombre' => 'required|string|max:255',
            'slug' => 'required|string|max:255|unique:sub_sub_subcategories,slug',
            'main_category_id' => 'required|exists:main_categories,id',
            'category_id' => 'required|exists:categories,id',
            'subcategory_id' => 'required|exists:subcategories,id',
            'sub_subcategory_id' => 'required|exists:sub_subcategories,id',
        ]);

        SubSubSubcategory::create($request->only([
            'nombre',
            'slug',
            'main_category_id',
            'category_id',
            'subcategory_id',
            'sub_subcategory_id',
        ]));

        return redirect()->route('admin.createSubSubSubcategory')->with('success', 'SubSubSubcategoría creada correctamente');
    }

    public function shopSettings()
    {
        return view('admin.shop-settings', [
            'enabled' => Setting::shopEnabled(),

            'bannerEnabled' => Setting::bannerEnabled(),
            'bannerText'    => Setting::bannerText(),
            'bannerColor'   => Setting::bannerColor(),
            'bannerStart'   => Setting::bannerStart(),
            'bannerEnd'     => Setting::bannerEnd(),
        ]);
    }


    public function toggleShop()
    {
        $enabled = Setting::shopEnabled();

        Setting::updateOrCreate(
            ['key' => 'shop_enabled'],
            ['value' => $enabled ? 0 : 1]
        );

        return back()->with('success', 'Estado de la tienda actualizado');
    }

    public function updateBanner(Request $request)
    {

        $autoToggle = $request->has('banner_enabled')
            && !$request->filled('banner_title')
            && !$request->filled('banner_text');

        Setting::updateOrCreate(
            ['key' => 'banner_enabled'],
            ['value' => (int) $request->banner_enabled]
        );

        Setting::updateOrCreate(
            ['key' => 'banner_title'],
            ['value' => $request->banner_title ?: '']
        );

        Setting::updateOrCreate(
            ['key' => 'banner_text'],
            ['value' => $request->banner_text ?: '']
        );

        Setting::updateOrCreate(
            ['key' => 'banner_color'],
            ['value' => $request->banner_color]
        );

        Setting::updateOrCreate(
            ['key' => 'banner_start'],
            ['value' => $request->banner_start ?: '']
        );

        Setting::updateOrCreate(
            ['key' => 'banner_end'],
            ['value' => $request->banner_end ?: '']
        );

        if ($autoToggle) {
            return back();
        }
        return back()->with('success', 'Banner actualizado.');
    }
    /** Comprueba si ya existe un camino de complementos obligatorios entre dos productos. */
    private function hasRequiredComplementPath(int $fromProductId, int $targetProductId, array $visited = []): bool
    {
        if ($fromProductId === $targetProductId) {
            return true;
        }

        if (in_array($fromProductId, $visited, true)) {
            return false;
        }

        $visited[] = $fromProductId;

        $children = DB::table('product_complements')
            ->where('product_id', $fromProductId)
            ->where('type', 'required')
            ->pluck('complement_product_id');

        foreach ($children as $childId) {
            if ($this->hasRequiredComplementPath((int) $childId, $targetProductId, $visited)) {
                return true;
            }
        }

        return false;
    }

}
