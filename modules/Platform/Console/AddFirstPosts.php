<?php

namespace Modules\Platform\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Modules\Platform\Models\Post;

/** Adds the posts about the first days, from resources/blog. A post that exists is left as staff edited it. */
class AddFirstPosts extends Command
{
    protected $signature = 'blog:first-posts';

    protected $description = 'Add the posts about the first days of the site, if they are missing';

    public function handle(): int
    {
        foreach (File::files(dirname(__DIR__).'/resources/blog') as $file) {
            // First line: title. Second line: summary. Then the text. The file name is the day and the address.
            [$title, $summary, $body] = explode("\n", $file->getContents(), 3);
            $name = $file->getFilenameWithoutExtension();
            $post = Post::query()->firstOrCreate(['slug' => substr($name, 11)], [
                'title' => trim($title, '# '), 'summary' => trim($summary), 'body' => trim($body),
                'happened_on' => substr($name, 0, 10), 'published_at' => now(),
            ]);
            $this->line(($post->wasRecentlyCreated ? 'Added: ' : 'Already there: ').$post->slug);
        }

        return self::SUCCESS;
    }
}
