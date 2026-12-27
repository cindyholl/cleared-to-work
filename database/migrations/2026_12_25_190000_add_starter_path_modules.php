<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('starter_path_modules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('starter_path_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->unsignedSmallInteger('position');
            $table->timestamps();

            $table->unique(['starter_path_id', 'position']);
        });

        Schema::create('starter_path_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('starter_path_module_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->unsignedSmallInteger('position');
            $table->timestamps();

            $table->unique(['starter_path_module_id', 'position']);
        });

        Schema::table('starter_path_items', function (Blueprint $table) {
            $table->foreignId('starter_path_module_id')->nullable()->after('starter_path_id')->constrained()->nullOnDelete();
            $table->foreignId('starter_path_part_id')->nullable()->after('starter_path_module_id')->constrained()->nullOnDelete();
        });

        Schema::create('learning_path_modules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('learning_path_id')->constrained()->cascadeOnDelete();
            $table->foreignId('starter_path_module_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 120);
            $table->unsignedSmallInteger('position');
            $table->timestamps();

            $table->unique(['learning_path_id', 'position']);
        });

        Schema::create('learning_path_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('learning_path_module_id')->constrained()->cascadeOnDelete();
            $table->foreignId('starter_path_part_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 120);
            $table->unsignedSmallInteger('position');
            $table->timestamps();

            $table->unique(['learning_path_module_id', 'position']);
        });

        Schema::table('learning_path_lessons', function (Blueprint $table) {
            $table->foreignId('learning_path_module_id')->nullable()->after('learning_path_id')->constrained()->nullOnDelete();
            $table->foreignId('learning_path_part_id')->nullable()->after('learning_path_module_id')->constrained()->nullOnDelete();
        });

        Schema::table('lessons', function (Blueprint $table) {
            $table->boolean('starter_text_saved')->default(false)->after('locked');
        });

        $this->regroupStarterPaths();
        $this->regroupCompanyStarterPaths();
        $this->clearTextPlaceholders();
    }

    public function down(): void
    {
        Schema::table('lessons', function (Blueprint $table) {
            $table->dropColumn('starter_text_saved');
        });

        Schema::table('learning_path_lessons', function (Blueprint $table) {
            $table->dropConstrainedForeignId('learning_path_part_id');
            $table->dropConstrainedForeignId('learning_path_module_id');
        });

        Schema::dropIfExists('learning_path_parts');
        Schema::dropIfExists('learning_path_modules');

        Schema::table('starter_path_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('starter_path_part_id');
            $table->dropConstrainedForeignId('starter_path_module_id');
        });

        Schema::dropIfExists('starter_path_parts');
        Schema::dropIfExists('starter_path_modules');
    }

    private function regroupStarterPaths(): void
    {
        $paths = DB::table('starter_paths')->orderBy('id')->get();

        foreach ($paths as $path) {
            $items = DB::table('starter_path_items')
                ->where('starter_path_id', $path->id)
                ->orderBy('position')
                ->orderBy('id')
                ->get();

            $moduleId = null;
            $partId = null;
            $modulePosition = 0;
            $partPosition = 0;
            $lessonPosition = 0;
            $markerIds = [];

            foreach ($items as $item) {
                if ($item->kind === 'heading') {
                    $modulePosition++;
                    $partPosition = 0;
                    $partId = null;
                    $moduleId = DB::table('starter_path_modules')->insertGetId([
                        'starter_path_id' => $path->id,
                        'title' => (string) $item->title,
                        'position' => $modulePosition,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $markerIds[] = $item->id;

                    continue;
                }

                if ($item->kind === 'subheading') {
                    if ($moduleId === null) {
                        $modulePosition++;
                        $moduleId = DB::table('starter_path_modules')->insertGetId([
                            'starter_path_id' => $path->id,
                            'title' => 'Module '.$modulePosition,
                            'position' => $modulePosition,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }

                    $partPosition++;
                    $partId = DB::table('starter_path_parts')->insertGetId([
                        'starter_path_module_id' => $moduleId,
                        'title' => (string) $item->title,
                        'position' => $partPosition,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $markerIds[] = $item->id;

                    continue;
                }

                if ($item->kind === 'break') {
                    $markerIds[] = $item->id;

                    continue;
                }

                if ($moduleId === null) {
                    $modulePosition++;
                    $moduleId = DB::table('starter_path_modules')->insertGetId([
                        'starter_path_id' => $path->id,
                        'title' => 'Module '.$modulePosition,
                        'position' => $modulePosition,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                $lessonPosition++;
                DB::table('starter_path_items')->where('id', $item->id)->update([
                    'starter_path_module_id' => $moduleId,
                    'starter_path_part_id' => $partId,
                    'position' => 20000 + $lessonPosition,
                ]);
            }

            if ($markerIds !== []) {
                DB::table('starter_path_items')->whereIn('id', $markerIds)->delete();
            }

            $lessons = DB::table('starter_path_items')
                ->where('starter_path_id', $path->id)
                ->orderBy('position')
                ->orderBy('id')
                ->get();

            foreach ($lessons as $index => $lesson) {
                DB::table('starter_path_items')->where('id', $lesson->id)->update([
                    'position' => $index + 1,
                ]);
            }
        }
    }

    private function regroupCompanyStarterPaths(): void
    {
        $paths = DB::table('learning_paths')->where('is_starter', true)->orderBy('id')->get();
        $starterModules = DB::table('starter_path_modules')->orderBy('position')->get()->groupBy('starter_path_id');
        $starterParts = DB::table('starter_path_parts')->orderBy('position')->get()->groupBy('starter_path_module_id');
        $starterItems = DB::table('starter_path_items')->get()->keyBy('id');

        foreach ($paths as $path) {
            $moduleMap = [];
            $partMap = [];
            $modules = $starterModules->get($path->starter_path_id, collect());

            foreach ($modules as $module) {
                $companyModuleId = DB::table('learning_path_modules')->insertGetId([
                    'company_id' => $path->company_id,
                    'learning_path_id' => $path->id,
                    'starter_path_module_id' => $module->id,
                    'title' => $module->title,
                    'position' => $module->position,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $moduleMap[$module->id] = $companyModuleId;

                foreach ($starterParts->get($module->id, collect()) as $part) {
                    $partMap[$part->id] = DB::table('learning_path_parts')->insertGetId([
                        'company_id' => $path->company_id,
                        'learning_path_module_id' => $companyModuleId,
                        'starter_path_part_id' => $part->id,
                        'title' => $part->title,
                        'position' => $part->position,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            $items = DB::table('learning_path_lessons')
                ->where('learning_path_id', $path->id)
                ->orderBy('position')
                ->orderBy('id')
                ->get();

            $markerIds = [];
            $fallbackModuleId = $moduleMap === [] ? null : reset($moduleMap);
            $currentModuleId = $fallbackModuleId;
            $currentPartId = null;
            $lessonPosition = 0;

            foreach ($items as $item) {
                if ($item->kind !== 'lesson') {
                    $markerIds[] = $item->id;

                    if ($item->kind === 'heading') {
                        $currentPartId = null;
                    }

                    continue;
                }

                $starterItem = $item->starter_path_item_id ? $starterItems->get($item->starter_path_item_id) : null;
                $moduleId = $starterItem && $starterItem->starter_path_module_id
                    ? ($moduleMap[$starterItem->starter_path_module_id] ?? $currentModuleId)
                    : $currentModuleId;
                $partId = $starterItem && $starterItem->starter_path_part_id
                    ? ($partMap[$starterItem->starter_path_part_id] ?? null)
                    : $currentPartId;

                if ($moduleId === null && $fallbackModuleId !== null) {
                    $moduleId = $fallbackModuleId;
                }

                $lessonPosition++;
                DB::table('learning_path_lessons')->where('id', $item->id)->update([
                    'learning_path_module_id' => $moduleId,
                    'learning_path_part_id' => $partId,
                    'position' => 20000 + $lessonPosition,
                ]);

                $currentModuleId = $moduleId;
                $currentPartId = $partId;
            }

            if ($markerIds !== []) {
                DB::table('learning_path_lessons')->whereIn('id', $markerIds)->delete();
            }

            $lessons = DB::table('learning_path_lessons')
                ->where('learning_path_id', $path->id)
                ->orderBy('position')
                ->orderBy('id')
                ->get();

            foreach ($lessons as $index => $lesson) {
                DB::table('learning_path_lessons')->where('id', $lesson->id)->update([
                    'position' => $index + 1,
                ]);
            }
        }
    }

    private function clearTextPlaceholders(): void
    {
        $lessons = DB::table('starter_lessons')
            ->where('type', 'text')
            ->whereIn('title', [
                'Who Do You Call? Numbers to Save',
                'Read the Label: The Symbols',
            ])
            ->get();

        foreach ($lessons as $lesson) {
            $previous = $lesson->body;

            DB::table('starter_lessons')->where('id', $lesson->id)->update([
                'body' => null,
                'updated_at' => now(),
            ]);

            DB::table('lessons')
                ->where('starter_lesson_id', $lesson->id)
                ->where(function ($query) use ($previous): void {
                    $query->whereNull('body');

                    if (is_string($previous)) {
                        $query->orWhere('body', $previous);
                    }
                })
                ->update([
                    'body' => null,
                    'updated_at' => now(),
                ]);
        }
    }
};
