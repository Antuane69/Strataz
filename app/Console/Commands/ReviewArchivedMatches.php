<?php

namespace App\Console\Commands;

use App\Models\FootballFixture;
use App\Models\NflGame;
use App\Services\PostMatchReviewService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('pixelstats:post-match-review {--league=all : nfl, football o all} {--recent : Revisar partidos recientes y archivos sin evaluación}')]
#[Description('Genera y actualiza las evaluaciones posteriores de los partidos archivados')]
class ReviewArchivedMatches extends Command
{
    protected $aliases = ['strataz:post-match-review'];

    public function handle(PostMatchReviewService $reviews): int
    {
        $league = $this->option('league');
        if (! in_array($league, ['all', 'nfl', 'football'], true)) {
            $this->error('Liga inválida.');

            return self::FAILURE;
        }
        foreach ($league === 'all' ? ['nfl', 'football'] : [$league] as $sport) {
            $query = $sport === 'nfl' ? NflGame::whereIn('status', ['FT', 'AOT']) : FootballFixture::where('league_id', config('pixelstats.football.league'))->where('status', 'FT');
            $query->whereNotNull('finalized_at')->whereNotNull('final_snapshot');
            if ($this->option('recent')) {
                $query->where(fn ($query) => $query->whereNull('post_match_reviewed_at')->orWhere('finalized_at', '>=', now()->subDays(7)));
            }
            $changed = 0;
            $query->select('id')->chunkById(30, function ($matches) use ($reviews, &$changed): void {
                foreach ($matches as $match) {
                    if ($reviews->refresh($match)) {
                        $changed++;
                    }
                }
            });
            $this->info($sport.': '.$changed.' evaluaciones generadas o actualizadas.');
        }

        return self::SUCCESS;
    }
}
