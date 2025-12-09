<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $assets = $user->assets()->get();

        return response()->json([
            'balance' => $user->balance,
            'assets' => $assets,
        ]);
    }
}
