<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('newsletter_subscribers', function (Blueprint $table) {
            // Link registration-time newsletter opt-ins to the account so its email verification can verify the subscription.
            $table->uuid('registration_user_uuid')->nullable();
        });
    }

    public function down()
    {
        Schema::table('newsletter_subscribers', function (Blueprint $table) {
            $table->dropColumn('registration_user_uuid');
        });
    }
};