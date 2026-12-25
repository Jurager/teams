<?php

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Jurager\Teams\Models\Group;
use Jurager\Teams\Tests\Fixtures\Article;
use Jurager\Teams\Tests\Fixtures\OwnedArticle;

enum OverridePermission: string
{
    case View = 'products.view';
}

afterEach(fn () => Relation::morphMap([], false));

it('lists the records whose rules decide the access of the member', function (string $recipient) {
    $team = team();
    $member = $team->member(member($team, ['products.view']));
    $target = match ($recipient) {
        'user' => $member,
        'role' => $member->role(),
        'group' => $team->groups()->create(['code' => 'editors'])->add($member->user),
    };

    $target->forbid('products.view')->on('catalog.product', 7);
    $target->allow('products.view')->on('catalog.product', 9);
    $target->forbid('products.edit')->on('catalog.product', 11);
    $target->forbid('products.view')->on('catalog.brand', 13);
    $team->member(member($team))->forbid('products.view')->on('catalog.product', 15);

    expect($member->overrides('products.view', 'catalog.product'))->toBe([7 => false, 9 => true])
        ->and($member->overrides(OverridePermission::View, 'catalog.brand'))->toBe([13 => false])
        ->and($member->overrides('products.view', 'catalog.price'))->toBe([]);
})->with(['user', 'role', 'group']);

it('agrees with the check of every record', function (bool $preload) {
    $this->freezeTime();
    $team = team();
    $member = $team->member(member($team, ['products.view']));
    $group = $team->groups()->create(['code' => 'editors'])->grant('products.edit')->add($member->user);
    $role = $member->role();

    $role->forbid('products.*')->on('products', 1);
    $role->allow('products.delete')->on('products', 2);
    $role->forbid('products.edit')->on('products', 3);
    $group->forbid('products.view')->on('products', 4);
    $member->allow('products.view')->on('products', 4);
    $member->allow('products.*')->on('products', 5);
    $member->forbid('products.view')->until(now()->subMinute())->on('products', 6);

    if ($preload) {
        $member->load();
    }

    foreach (['products.view', 'products.edit', 'products.delete'] as $permission) {
        $overrides = $member->overrides($permission, 'products');

        foreach (range(1, 7) as $key) {
            expect($overrides[$key] ?? $member->can($permission))->toBe($member->can($permission, 'products', $key), "{$permission} on {$key}");
        }

        expect($overrides)->not->toHaveKeys([6, 7]);
    }
})->with([false, true]);

it('needs any of the permissions and lets a forbid of one of them win', function () {
    $team = team();
    $member = $team->member(member($team));
    $permissions = ['orders.perform', 'orders.perform.confirm'];

    $member->allow('orders.perform.confirm')->on('orders', 1);
    $member->allow('orders.perform')->on('orders', 2);
    $member->forbid('orders.perform.confirm')->on('orders', 2);
    $member->forbid('orders.perform')->on('orders', 3);
    $member->allow('orders.perform.confirm')->on('orders', 3);

    expect($member->overrides($permissions, 'orders'))->toBe([1 => true, 2 => false, 3 => false])
        ->and($member->overrides(array_reverse($permissions), 'orders'))->toBe([1 => true, 2 => false, 3 => false])
        ->and($member->overrides([], 'orders'))->toBe([]);
});

it('finds the rules on models by class and by morph alias', function () {
    Relation::morphMap(['article' => Article::class]);
    $team = team();
    $member = $team->member(member($team, ['articles.*']));
    $article = article($team);
    $member->forbid('articles.view')->on($article);

    expect($member->overrides('articles.view', Article::class))->toBe([$article->id => false])
        ->and($member->overrides('articles.view', 'article'))->toBe([$article->id => false]);
});

it('lists the models that a member may access', function (array $permissions, array $expected) {
    $team = team();
    $member = $team->member(member($team, $permissions));
    $articles = [article($team), article($team), article($team)];
    $member->forbid('articles.view')->on($articles[0]);
    $member->allow('articles.view')->on($articles[1]);
    $overrides = $member->overrides('articles.view', Article::class);

    $listed = Article::query()->when(
        $member->can('articles.view'),
        fn ($query) => $query->whereKeyNot(array_keys($overrides, false, true)),
        fn ($query) => $query->whereKey(array_keys($overrides, true, true)),
    );

    expect($listed->pluck('id')->all())->toBe(array_map(fn (int $index): int => $articles[$index]->id, $expected));
})->with([
    'with the permission' => [['articles.view'], [1, 2]],
    'without the permission' => [[], [1]],
]);

it('returns nothing for the owner, global groups and users outside the team', function () {
    $team = team();
    $stranger = user();
    $support = member($team);
    $team->member($team->owner)->forbid('products.view')->on('products', 1);
    $team->member($stranger)->forbid('products.view')->on('products', 1);
    $team->member($support)->forbid('products.view')->on('products', 1);
    Group::create(['code' => 'support'])->grant('products.*')->add($support);

    expect($team->member($team->owner)->overrides('products.view', 'products'))->toBe([])
        ->and($team->member($stranger)->overrides('products.view', 'products'))->toBe([])
        ->and($team->member($support)->overrides('products.view', 'products'))->toBe([]);
});

it('does not ask models without data who owns them', function () {
    $model = new class extends OwnedArticle
    {
        public function isOwner($user): bool
        {
            throw new LogicException('Only a loaded record knows its owner.');
        }
    };
    $team = team();
    $member = $team->member(member($team));
    $member->forbid('articles.view')->on($model::class, 5);

    expect($member->overrides('articles.view', $model::class))->toBe([5 => false]);
});

it('runs the same number of queries whatever the number of records', function () {
    $team = team();
    $user = member($team, ['products.view']);
    $count = function () use ($team, $user): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $team->member($user)->overrides('products.view', 'products');

        return count(DB::getQueryLog());
    };

    $team->member($user)->forbid('products.view')->on('products', 1);
    $expected = $count();

    foreach (range(2, 20) as $key) {
        $team->member($user)->forbid('products.view')->on('products', $key);
    }

    expect($count())->toBe($expected);
});

it('rejects an invalid type', function () {
    $team = team();
    $member = $team->member(member($team));

    expect(fn () => $member->overrides('products.view', ' '))->toThrow(InvalidArgumentException::class);
});
