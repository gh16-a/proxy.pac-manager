<?php

declare(strict_types=1);

namespace App\Story;

use Zenstruck\Foundry\Story;

final class AppStory extends Story
{
    public function build(): void
    {
        UsersStory::load();
        ProxyServersStory::load();
        PacRulesStory::load();
    }
}
