<?php

use App\Models\Canvas;
use App\Models\Project;
use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);

$user = User::first();
$canvas = Canvas::first();
$project = Project::first();

$request = Request::create('/canvases/'.$canvas->public_id.'/move', 'PATCH', [
    'project_id' => $project->public_id,
]);
$request->setUserResolver(fn () => $user);

$response = $kernel->handle($request);
echo 'Status: '.$response->getStatusCode()."\n";
echo 'Content: '.$response->getContent()."\n";
