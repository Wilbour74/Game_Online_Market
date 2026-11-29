<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seller_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('type')->nullable();

            // Identité (jamais publique, sauf l'adresse d'un vendeur pro).
            $table->string('firstname', 100)->nullable();
            $table->string('lastname', 100)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('address_line')->nullable();
            $table->string('postal_code', 10)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('pseudo', 30)->nullable()->unique();

            // Vendeur professionnel.
            $table->string('company_name', 150)->nullable();
            $table->string('siren', 9)->nullable();
            $table->string('contact_email')->nullable();

            // Chemin sur le disque privé, jamais une URL.
            $table->string('identity_document_path')->nullable();

            // Chiffré par le cast `encrypted` : le texte chiffré est long.
            $table->text('iban')->nullable();

            $table->timestamp('commitments_accepted_at')->nullable();
            $table->text('rejection_reason')->nullable();

            // Date après laquelle les données gardées par obligation légale sont effacées.
            $table->timestamp('retained_until')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seller_profiles');
    }
};
