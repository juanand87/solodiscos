<?php
return [
    'paths'=>['api/v1/mobile/*'],
    'allowed_methods'=>['GET','POST','OPTIONS'],
    'allowed_origins'=>['https://localhost','capacitor://localhost'],
    'allowed_origins_patterns'=>[],
    'allowed_headers'=>['Content-Type','Accept','X-SoloDiscos-Client'],
    'exposed_headers'=>[], 'max_age'=>600, 'supports_credentials'=>false,
];
