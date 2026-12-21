<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Clinical attachments
|--------------------------------------------------------------------------
|
| Where the images and PDFs on a clinical note are stored. The default is the
| private local disk, which is right on a machine that keeps its disk and wrong
| on a serverless deployment whose filesystem is thrown away with the instance:
| a patient's report would vanish on the next cold start, and a signed link
| would land on an instance that never saw the upload.
|
| `storage` names the disk (see config/filesystems.php). A production
| deployment that leaves it on a local disk is refused at upload time rather
| than losing documents quietly.
|
*/

return [

    'attachments_disk' => env('MEDICAL_ATTACHMENTS_DISK', 'local'),

];
