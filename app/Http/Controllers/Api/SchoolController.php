<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\SchoolResource;

class SchoolController extends Controller
{
    public function show(): SchoolResource
    {
        $school = $this->currentSchool();

        abort_unless($school, 403, 'No school context is active. Select or provide a school first.');

        return new SchoolResource($school);
    }
}
