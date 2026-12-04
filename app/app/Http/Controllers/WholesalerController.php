<?php

namespace App\Http\Controllers;

use App\Models\Wholesaler;
use Illuminate\Http\Request;

class WholesalerController extends Controller
{
    public function index()
    {
        return view('portal.wholesalers', ['suppliers' => Wholesaler::orderBy('name')->orderBy('id')->paginate(25)]);
    }

    public function form(?Wholesaler $wholesaler = null)
    {
        return view('portal.wholesaler-form', ['supplier' => $wholesaler ?? new Wholesaler()]);
    }

    public function save(Request $request, ?Wholesaler $wholesaler = null)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255', 'contact' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:50', 'email' => 'nullable|email:rfc|max:254',
            'conditions' => 'nullable|string|max:8000',
        ]);
        ($wholesaler ?? new Wholesaler())->fill($data)->save();
        return redirect()->route('admin.wholesalers')->with('status', 'Mayorista guardado.');
    }
}
