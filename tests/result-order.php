<?php

declare(strict_types=1);

// Dependency-only bootstrap: no Craft application, database, events or votes.
$autoload = $argv[1] ?? '';
if (!is_file($autoload)) {
    throw new RuntimeException('Usage: php tests/result-order.php /path/to/vendor/autoload.php');
}
$loader = require $autoload;
$loader->addPsr4('twentyfourhoursmedia\\poll\\', dirname(__DIR__) . '/src/', true);

use craft\elements\User;
use twentyfourhoursmedia\poll\services\ResultService;

/** Assert fixture output without relying on PHP assertion settings. */
function expectOrder(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo "PASS: $message\n";
}

$service = (new ReflectionClass(ResultService::class))->newInstanceWithoutConstructor();
$order = new ReflectionMethod(ResultService::class, '_orderUsersByIds');
$alpha = (new ReflectionClass(User::class))->newInstanceWithoutConstructor();
$alpha->id = 11;
$alpha->username = 'Alpha';
$zulu = (new ReflectionClass(User::class))->newInstanceWithoutConstructor();
$zulu->id = 22;
$zulu->username = 'Zulu';

// The database returns alphabetical order, while Zulu participated most recently.
$users = $order->invoke($service, [11 => $alpha, 22 => $zulu], [22, 33, 11]);
expectOrder(array_keys($users) === [22, 11], 'Display follows participation order and skips missing users');
expectOrder($order->invoke($service, [11 => $alpha], []) === [], 'Empty selection has no users');
expectOrder($order->invoke($service, [], [11]) === [], 'Deleted users leave an empty display');
expectOrder(array_keys($order->invoke($service, [11 => $alpha, 22 => $zulu], [22])) === [22], 'Users outside the selection are excluded');
expectOrder(array_keys($order->invoke($service, [11 => $alpha], [11, 11])) === [11], 'Historical duplicate IDs do not duplicate users');

// Render the shipped results example with neutral, entirely synthetic values.
$documentation = file_get_contents(dirname(__DIR__) . '/doc/get-results.md');
if (!preg_match('/```twig\s*(.*?)```/s', $documentation, $matches)) {
    throw new RuntimeException('Documented result template not found');
}
// Project the displayed fields so Twig cannot lazy-load Craft element relations.
$viewUsers = array_map(static fn(User $user): object => (object)['username' => $user->username], array_values($users));
$result = (object)[
    'count' => 2,
    'userIds' => [22, 11],
    'users' => $viewUsers,
    'byAnswer' => [(object)[
        'answer' => (object)['label' => 'Fixture answer'],
        'count' => 2,
        'percent' => 100,
        'userIds' => [22, 11],
        'users' => $viewUsers,
    ]],
];
$facade = new class($result) {
    public function __construct(private object $result)
    {
    }

    public function results(mixed $poll, array $options): object
    {
        return $this->result;
    }
};
$twig = new Twig\Environment(new Twig\Loader\ArrayLoader(['results' => $matches[1]]), [
    'autoescape' => 'html',
    'strict_variables' => true,
]);
$html = $twig->render('results', [
    'craft' => (object)['poll' => $facade],
    'poll' => (object)['title' => 'Local fixture poll'],
]);
$text = preg_replace('/\s+/', ' ', strip_tags($html));
expectOrder(substr_count($text, 'Zulu, Alpha') === 2, 'Documented poll and answer views show participant order');
expectOrder(str_contains($text, 'Total submissions: 2'), 'Result view preserves the total');
expectOrder(str_contains($text, '100%'), 'Result view preserves answer percentage');

// Render the actual CP content template; only the outer Craft layout and URL helpers are fixtures.
$cpTwig = new Twig\Environment(new Twig\Loader\ArrayLoader([
    '_layouts/cp' => '{% block content %}{% endblock %}',
    'poll/results' => file_get_contents(dirname(__DIR__) . '/src/templates/_poll_results.twig'),
]), ['autoescape' => 'html', 'strict_variables' => true]);
$cpTwig->addFilter(new Twig\TwigFilter('t', static fn(string $text, string $category): string => $text));
$cpTwig->addFunction(new Twig\TwigFunction('url', static fn(string $path): string => '/fixture/' . $path));
$cpTwig->addFunction(new Twig\TwigFunction('actionUrl', static fn(string $path, array $params): string => '/fixture/' . $path));
$cpTwig->addFunction(new Twig\TwigFunction('csrfInput', static fn(): string => ''));
$cpContext = [
    'poll' => (object)['id' => 1, 'title' => 'Local fixture poll'],
    'simple_results' => $result,
];
$cpHtml = $cpTwig->render('poll/results', $cpContext);
expectOrder(str_contains($cpHtml, 'Fixture answer') && str_contains($cpHtml, '2 votes') && str_contains($cpHtml, '100%'), 'Actual CP results template renders fixture totals and share');
$cpContext['simple_results'] = (object)['count' => 0, 'byAnswer' => []];
$emptyHtml = $cpTwig->render('poll/results', $cpContext);
expectOrder(str_contains($emptyHtml, '<td>0</td>') && !str_contains($emptyHtml, 'Fixture answer'), 'Actual CP template renders empty results');
