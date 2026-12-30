<?php

namespace App\Console\Commands;

use App\Jobs\PublishScheduledArticle;
use App\Models\Article;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('articles:dispatch-scheduled')]
#[Description('Dispatch due editorial publication jobs to the Laravel queue')]
class DispatchScheduledArticlesCommand extends Command
{
    public function handle(): int
    {
        $dispatched = 0;

        Article::query()
            ->where('status', 'scheduled')
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', now('UTC'))
            ->select('id')
            ->chunkById(100, function ($articles) use (&$dispatched): void {
                foreach ($articles as $article) {
                    PublishScheduledArticle::dispatch($article->id);
                    $dispatched++;
                }
            });

        $this->info("Dispatched {$dispatched} scheduled publication job(s).");

        return self::SUCCESS;
    }
}
