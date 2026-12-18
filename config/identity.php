<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Identity and doctor verification
|--------------------------------------------------------------------------
|
| The owner decided that registering on the platform is itself the verification
| step: there is no external medical-council or syndicate integration, and the
| licence number is stored as a required data field without external checking.
|
| The safe superset is implemented here: a doctor starts as `pending` and a
| provider administrator activates the profile. If the owner later confirms that
| registration alone is enough, set DOCTOR_APPROVAL_REQUIRED=false and new
| profiles start `verified`; no schema or code change is needed.
|
*/

return [

    'doctor_approval_required' => env('DOCTOR_APPROVAL_REQUIRED', true),

];
