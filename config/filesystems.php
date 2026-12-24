<?php
return [
 'default'=>'local',
 'disks'=>['local'=>['driver'=>'local','root'=>env('WMS_PRIVATE_STORAGE')?:storage_path('app/private'),'serve'=>false,'throw'=>true]],
 'links'=>[],
];
