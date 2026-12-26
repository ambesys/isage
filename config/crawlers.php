<?php

/*
| AI crawlers by the name they use in robots.txt. Settings → SEO decides
| whether each group may visit. Well-behaved crawlers follow robots.txt;
| it does not stop the others.
*/
return [
    // Collect pages to train models. Search and answers do not need these.
    'ai_training' => ['GPTBot', 'ClaudeBot', 'Google-Extended', 'Applebot-Extended', 'CCBot', 'meta-externalagent', 'Bytespider', 'Amazonbot'],

    // Look pages up to answer a question, usually with a link to the source.
    'ai_answers' => ['OAI-SearchBot', 'ChatGPT-User', 'Claude-SearchBot', 'Claude-User', 'PerplexityBot', 'Perplexity-User'],
];
