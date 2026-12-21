<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class Workspace extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $hidden = ['webhook_hash', 'recipients'];

    public function rows(string $table): Builder
    {
        return DB::table($table)->where("$table.workspace_id", $this->id);
    }

    public function add(string $table, array $fields): int
    {
        return $this->rows($table)->insertGetId(['workspace_id' => $this->id, 'created_at' => now()] + $fields);
    }

    public function row(string $table, int $id, bool $lock = false): object
    {
        if ($lock) {
            $this->reserveWrite();
        }
        $query = $this->rows($table)->where('id', $id);

        return ($lock ? $query->lockForUpdate() : $query)->first() ?? abort(404);
    }

    // SQLite ignores FOR UPDATE. Acquire its write lock before reading a
    // mutable record, including on PHP versions without BEGIN IMMEDIATE.
    private function reserveWrite(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::table('workspaces')->where('id', $this->id)->update(['slug' => DB::raw('slug')]);
        }
    }

    public function audit(string $entity, int $id, string $action, array $changes = []): void
    {
        $this->add('audit_logs', ['actor_id' => Auth::id(), 'entity' => $entity, 'entity_id' => $id, 'action' => $action, 'changes' => json_encode($changes)]);
    }

    public function number(string $kind): string
    {
        // Lock the parent even when allocating the first number of a new year.
        $this->reserveWrite();
        self::whereKey($this->id)->lockForUpdate()->firstOrFail();
        $year = now()->year;
        $q = $this->rows('sequences')->where(compact('kind', 'year'));
        $seq = $q->lockForUpdate()->first();
        $n = ($seq->last_number ?? 0) + 1;
        if ($seq) {
            $q->update(['last_number' => $n]);
        } else {
            $this->add('sequences', compact('year', 'kind') + ['last_number' => $n]);
        }

        return sprintf('%s-%d-%04d', $kind === 'invoice' ? $this->prefix : 'REQ', $year, $n);
    }

    public static function faviconHref(): ?string
    {
        try {
            if (! Schema::hasColumn('workspaces', 'favicon')) {
                return null;
            }
            $favicon = static::query()->value('favicon');
        } catch (Throwable) {
            return null;
        }

        return is_string($favicon) && $favicon !== '' ? $favicon : null;
    }

    public function catalog()
    {
        return $this->rows('services')->where('active', true)->orderBy('sort_order')->orderBy('id');
    }

    public function recipients(array $services = []): array
    {
        $emails = $this->rows('services')->whereIn('id', $services)->pluck('recipients')->push($this->recipients);

        return $emails->flatMap(fn ($s) => explode(',', (string) $s))->map(fn ($s) => trim($s))->filter()->unique()->values()->all();
    }
}
