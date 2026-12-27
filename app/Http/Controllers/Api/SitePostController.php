<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LabProject;
use App\Models\SitePost;
use Illuminate\Http\JsonResponse;

/** What a Builder site's news section reads: the owner's published posts, newest first. */
final class SitePostController extends Controller
{
    public function index(LabProject $project): JsonResponse
    {
        $tz = $project->bookingSettingsOrDefault()->timezone;

        return response()->json([
            'posts' => $project->sitePosts()->live()->latest('published_at')->latest('id')->limit(24)->get()
                ->map(fn (SitePost $post) => $post->publicView($tz))->values(),
        ]);
    }

    public function show(LabProject $project, string $key): JsonResponse
    {
        $post = $project->sitePosts()->live()->where('key', $key)->first();
        abort_if($post === null, 404, 'ไม่พบบทความนี้');

        return response()->json(['post' => $post->publicView($project->bookingSettingsOrDefault()->timezone, withBody: true)]);
    }
}
