<?php

$mailer = env('MAIL_MAILER', 'log');
if ($mailer === 'resend' && !str_starts_with((string) env('RESEND_API_KEY'), 're_')) {
    $mailer = 'array';
}

return [
    'admin_digest_minutes' => (int) env('ADMIN_DIGEST_MINUTES', 0),
    'studio' => env('STUDIO_INBOX', 'contact@shorelinestack.com'),

    /*
    |--------------------------------------------------------------------------
    | Default Mailer
    |--------------------------------------------------------------------------
    |
    | This option controls the default mailer that is used to send all email
    | messages unless another mailer is explicitly specified when sending
    | the message. All additional mailers can be configured within the
    | "mailers" array. Examples of each type of mailer are provided.
    |
    */

    'default' => env('APP_ENV') === 'staging' && PHP_SAPI === 'cli-server'
        && env('APP_URL') === 'http://127.0.0.1:8190'
        && is_file(base_path('private/local-staging/mailpit.enabled'))
            ? 'mailpit' : $mailer,

    /*
    |--------------------------------------------------------------------------
    | Mailer Configurations
    |--------------------------------------------------------------------------
    |
    | Here you may configure all of the mailers used by your application plus
    | their respective settings. Several examples have been configured for
    | you and you are free to add your own as your application requires.
    |
    | Laravel supports a variety of mail "transport" drivers that can be used
    | when delivering an email. You may specify which one you're using for
    | your mailers below. You may also add additional mailers if needed.
    |
    | Supported: "smtp", "sendmail", "mailgun", "ses", "ses-v2",
    |            "postmark", "resend", "log", "array",
    |            "failover", "roundrobin"
    |
    */

    'mailers' => [
        'graph' => [
            'transport' => 'graph',
            'tenant' => env('GRAPH_TENANT_ID'),
            'client' => env('GRAPH_CLIENT_ID'),
            'certificate' => env('GRAPH_CERTIFICATE_PATH'),
            'key' => env('GRAPH_KEY_PATH'),
            'sender' => env('GRAPH_SENDER', 'contact@shorelinestack.com'),
        ],
        'mailpit' => [
            'transport' => 'smtp',
            'host' => '127.0.0.1',
            'port' => 1025,
            'timeout' => 4,
        ],

        'smtp' => [
            'transport' => 'smtp',
            'scheme' => env('MAIL_SCHEME'),
            'url' => env('MAIL_URL'),
            'host' => env('MAIL_HOST', '127.0.0.1'),
            'port' => env('MAIL_PORT', 2525),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            'timeout' => null,
            'local_domain' => env('MAIL_EHLO_DOMAIN', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
        ],

        'ses' => [
            'transport' => 'ses',
        ],

        'postmark' => [
            'transport' => 'postmark',
            // 'message_stream_id' => env('POSTMARK_MESSAGE_STREAM_ID'),
            // 'client' => [
            //     'timeout' => 5,
            // ],
        ],

        'resend' => [
            'transport' => 'resend',
            'from' => ['address' => 'notifications@mail.shorelinestack.com', 'name' => 'Shoreline Stack'],
            'reply_to' => ['address' => 'contact@shorelinestack.com', 'name' => 'Shoreline Stack'],
        ],

        'sendmail' => [
            'transport' => 'sendmail',
            'path' => env('MAIL_SENDMAIL_PATH', '/usr/sbin/sendmail -bs -i'),
        ],

        'log' => [
            'transport' => 'log',
            'channel' => env('MAIL_LOG_CHANNEL'),
        ],

        'array' => [
            'transport' => 'array',
        ],

        'failover' => [
            'transport' => 'failover',
            'mailers' => [
                'smtp',
                'log',
            ],
            'retry_after' => 60,
        ],

        'roundrobin' => [
            'transport' => 'roundrobin',
            'mailers' => [
                'ses',
                'postmark',
            ],
            'retry_after' => 60,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Global "From" Address
    |--------------------------------------------------------------------------
    |
    | You may wish for all emails sent by your application to be sent from
    | the same address. Here you may specify a name and address that is
    | used globally for all emails that are sent by your application.
    |
    */

    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'hello@example.com'),
        'name' => env('MAIL_FROM_NAME', env('APP_NAME', 'Laravel')),
    ],

];
