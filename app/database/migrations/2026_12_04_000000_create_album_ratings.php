<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up():void {
        Schema::create('album_ratings',function(Blueprint $table){
            $table->foreignId('album_id')->constrained()->cascadeOnDelete();
            $table->char('voter',64);
            $table->unsignedTinyInteger('stars');
            $table->primary(['album_id','voter']);
        });
    }
    public function down():void {Schema::dropIfExists('album_ratings');}
};
