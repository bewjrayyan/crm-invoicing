<?php

namespace App\Infrastructure\Legacy;

use HTMLPurifier;
use HTMLPurifier_Config;

final class LegacyHtmlPurifier
{
    private HTMLPurifier $purifier;

    public function __construct()
    {
        $config = HTMLPurifier_Config::createDefault();
        $config->set('Cache.DefinitionImpl', null);
        $config->set('Attr.AllowedFrameTargets', ['_blank']);
        $config->set('Core.EscapeNonASCIICharacters', true);
        $this->purifier = new HTMLPurifier($config);
    }

    public function purify(string $html): string
    {
        return $this->purifier->purify($html);
    }
}
