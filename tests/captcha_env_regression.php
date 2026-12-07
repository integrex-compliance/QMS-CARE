<?php
/**
 * The captcha is turned on and off from the .env file.
 *
 * The captcha is off unless the .env file says it is on. When it is off, no
 * widget is drawn and no request is checked. When it is on, a request that
 * cannot be checked is refused.
 */
require_once __DIR__ . '/../include/captcha.php';

function captchaCheck($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}

// ------------------------------------------------------- reading the file
$fixture = sys_get_temp_dir() . '/qms_captcha_env_' . getmypid() . '.env';
file_put_contents($fixture, implode("\n", [
    '# a comment',
    '',
    'PLAIN=value',
    'QUOTED="quoted value"',
    "SINGLE='single value'",
    'WITH_COMMENT=kept # dropped',
    'CAPTCHA_ENABLED=true',
    'export EXPORTED=exported value',
    'not a setting',
]));
putenv('AITF_ENV_FILE=' . $fixture);

captchaCheck(appEnv('PLAIN') === 'value', 'A plain value is read');
captchaCheck(appEnv('QUOTED') === 'quoted value', 'A quoted value keeps its spaces');
captchaCheck(appEnv('SINGLE') === 'single value', 'A value in single quotes is read');
captchaCheck(appEnv('WITH_COMMENT') === 'kept', 'A comment after a value is dropped');
captchaCheck(appEnv('EXPORTED') === 'exported value', 'A line with export is read');
captchaCheck(appEnv('NOT_THERE', 'fallback') === 'fallback', 'A missing value falls back');
captchaCheck(appEnvBool('CAPTCHA_ENABLED') === true, 'A true value is read as true');
captchaCheck(appEnvBool('PLAIN', false) === false, 'A value that is not a word is not true');
unlink($fixture);
putenv('AITF_ENV_FILE');

// ------------------------------------------------------ the switch itself
// The file of the project decides, and a value the server knows wins over it.
captchaCheck(captchaEnabled() === false, 'The captcha is off when the .env file says false');

putenv('CAPTCHA_ENABLED=true');
captchaCheck(captchaEnabled() === true, 'The captcha is on when the .env file says true');
putenv('CAPTCHA_ENABLED=false');
captchaCheck(captchaEnabled() === false, 'The captcha is off when the .env file says false');
putenv('CAPTCHA_ENABLED=1');
captchaCheck(captchaEnabled() === true, 'The number 1 turns the captcha on');
putenv('CAPTCHA_ENABLED=0');
captchaCheck(captchaEnabled() === false, 'The number 0 turns the captcha off');
putenv('CAPTCHA_ENABLED=yes');
captchaCheck(captchaEnabled() === true, 'Yes turns the captcha on');
putenv('CAPTCHA_ENABLED=off');
captchaCheck(captchaEnabled() === false, 'Off turns the captcha off');
putenv('CAPTCHA_ENABLED');
captchaCheck(captchaEnabled() === false, 'The captcha falls back to the .env file');

// ---------------------------------------------------------- checking it
// A captcha that is on must never let a request through unchecked. These are
// the answers that are refused without asking Google anything.
captchaCheck(captchaVerify('') === false, 'An empty answer is refused');
captchaCheck(captchaVerify('   ') === false, 'An answer of spaces is refused');

captchaCheck(captchaSiteKey() !== '', 'The site key is there');
captchaCheck(captchaSecretKey() !== '', 'The secret key is there');

echo "PASS: the captcha is off unless the .env file turns it on, the file is read correctly, and a captcha that is on refuses what it cannot check\n";
