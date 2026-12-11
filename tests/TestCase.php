<?php

namespace Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Schema;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Pages render without built assets or a running Vite server (e.g. in CI)
        $this->withoutVite();

        $this->createAdvisorTables();
    }

    /**
     * Schools, countries and courses come from the separate advisor_db database, which the
     * app only reads. Tests point that connection at in-memory SQLite (phpunit.xml) and get
     * empty tables with the columns the app reads, so they never touch a real database.
     */
    private function createAdvisorTables(): void
    {
        if (config('database.connections.advisor_db.driver') !== 'sqlite') {
            return;
        }

        $schema = Schema::connection('advisor_db');
        // Table names as the models declare them (Countries uses "country")
        $tables = [
            (new \App\Models\Universities)->getTable() => fn(Blueprint $t) => [$t->id(), $t->string('name'), $t->string('logo')->nullable(), $t->unsignedBigInteger('country_id')->nullable(), $t->timestamps()],
            (new \App\Models\Countries)->getTable() => fn(Blueprint $t) => [$t->id(), $t->string('name'), $t->string('currency')->nullable(), $t->text('description')->nullable(), $t->timestamps()],
            (new \App\Models\Courses)->getTable() => fn(Blueprint $t) => [$t->id(), $t->string('name'), $t->timestamps()],
        ];
        foreach ($tables as $name => $columns) {
            if (!$schema->hasTable($name)) {
                $schema->create($name, $columns);
            }
        }
    }
}
