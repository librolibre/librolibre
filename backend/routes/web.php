<?php

use App\Http\Controllers\Web\LoginController;
use App\Http\Controllers\Web\SpaController;
use Illuminate\Support\Facades\Route;

// Route::get('/', function () {
//     return view('welcome');
// });

Route::get('/login', [LoginController::class, 'index'])->name('login');

// Angular, servido por Laravel en el mismo dominio (Laravel Cloud): cualquier página que no sea la API,
// su documentación, Sanctum ni /up devuelve el index.html de Angular. Sin build (en local), `/` sigue
// mostrando la página de Laravel - Laurence
Route::get('/{path?}', SpaController::class)
    ->where('path', '(?!(?:api|docs|sanctum|up)(?:/|$)).*');
