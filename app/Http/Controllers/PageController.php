<?php

namespace App\Http\Controllers;

use App\Support\Menu;
use Illuminate\Http\Request;

/** Trả về các trang giao diện (Blade). Dữ liệu được tải bằng JavaScript qua /api/v1. */
class PageController extends Controller
{
    public function home(Request $r)
    {
        $first = array_key_first(Menu::for($r->user()));
        return $first ? redirect('/' . Menu::ITEMS[$first]['path']) : response()->view('pages.no-access', [], 403);
    }

    public function show(Request $r, string $page)
    {
        abort_unless(isset(Menu::ITEMS[$page]), 404);
        return view("pages.$page", [
            'active' => $page,
            'title' => Menu::ITEMS[$page]['label'],
            'usesRange' => Menu::ITEMS[$page]['range'],
        ]);
    }
}
