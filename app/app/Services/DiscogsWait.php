<?php
namespace App\Services;
class DiscogsWait extends \RuntimeException {
    public function __construct(public int $seconds=60,string $message='Discogs está en pausa temporal.'){parent::__construct($message);}
}
