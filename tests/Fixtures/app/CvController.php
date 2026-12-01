<?php

namespace Xsamratx\ElementFlow\Tests\Fixtures\app;

use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

class CvController extends Controller
{
    public function show(int $id)
    {
        $cv = DB::table('cvs')->where('id', $id)->first();

        // The same query in a loop: Element Flow should warn about N+1.
        foreach ([1, 2, 3, 4] as $cvId) {
            DB::table('experiences')->where('cv_id', $cvId)->get();
        }

        return response()->json(['title' => $cv->title]);
    }

    public function store(SaveCvRequest $request)
    {
        return response()->json(['ok' => true]);
    }
}
