<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Controllers\BaseController;

class AdministrasiController extends Controller
{
    public function index(BaseController $base)
    {
        $access = $base->UserAccess('administrasi');
        abort_unless($access['view'], 403);
        return view('layout.Administrasi.index', $access);
    }
}
