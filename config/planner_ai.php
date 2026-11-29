<?php
return [
    'storage' => getenv('AGRINOTE_AI_STORAGE') ?: '/var/lib/agrinote/ai',
    'model' => getenv('AGRINOTE_AI_MODEL') ?: 'gpt-5-mini',
    'api_key' => getenv('OPENAI_API_KEY') ?: '',
    'daily_limit' => 20,
];
