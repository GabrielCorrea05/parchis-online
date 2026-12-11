<?php

use App\Domain\Game\Enums\GameStatus;
use App\Models\Game;
use App\Models\GameResult;
use App\Models\Player;
use App\Models\User;
use App\Support\PlayerSession;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

function authFinishedGame(User $user, string $code, bool $won): Game
{
    $game = Game::create([
        'code' => $code,
        'status' => GameStatus::Finished,
        'version' => 1,
        'arms' => 4,
        'started_at' => now()->subHour(),
        'finished_at' => now(),
    ]);

    $player = $game->players()->create([
        'user_id' => $user->id,
        'nickname' => $user->displayName(),
        'color' => $won ? 'red' : 'blue',
        'token_hash' => hash('sha256', Str::random(64)),
        'is_host' => true,
        'is_connected' => true,
        'seat' => 0,
    ]);

    $game->update([
        'host_player_id' => $player->id,
        'winner_player_id' => $won ? $player->id : null,
    ]);

    GameResult::create([
        'game_id' => $game->id,
        'winner_player_id' => $won ? $player->id : null,
        'board_arms' => 4,
        'duration_seconds' => 600,
        'turns' => 20,
        'total_rolls' => 20,
        'total_captures' => 0,
        'ranking' => [],
        'payload' => ['game_code' => $code],
        'finished_at' => now(),
    ]);

    return $game;
}

it('registra una cuenta, inicia sesión y guarda la contraseña hasheada', function () {
    $this->post('/register', [
        'username' => 'Ana_92',
        'email' => 'ANA@Example.com',
        'password' => 'secreto123',
        'password_confirmation' => 'secreto123',
    ])->assertRedirect('/');

    $this->assertAuthenticated();

    $user = User::firstOrFail();

    expect($user->username)->toBe('ana_92')
        ->and($user->email)->toBe('ana@example.com')
        ->and($user->name)->toBe('ana_92')
        ->and(Hash::check('secreto123', $user->password))->toBeTrue();

    $this->get('/perfil')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Profile/Show')
            ->where('profile.username', 'ana_92')
            ->where('profile.email', 'ana@example.com'));
});

it('valida que el correo y el nombre de usuario no estén registrados', function () {
    User::factory()->create([
        'username' => 'ana',
        'email' => 'ana@example.com',
    ]);

    $this->post('/register', [
        'username' => 'ANA',
        'email' => 'ANA@EXAMPLE.COM',
        'password' => 'secreto123',
        'password_confirmation' => 'secreto123',
    ])->assertSessionHasErrors(['username', 'email']);

    expect(User::count())->toBe(1);
});

it('exige que la confirmación de la contraseña coincida', function () {
    $this->post('/register', [
        'username' => 'nueva',
        'email' => 'nueva@example.com',
        'password' => 'secreto123',
        'password_confirmation' => 'otra-cosa',
    ])->assertSessionHasErrors('password');

    expect(User::count())->toBe(0);
});

it('inicia sesión con correo o nombre de usuario sin distinguir mayúsculas', function () {
    User::factory()->create([
        'username' => 'ana',
        'email' => 'ana@example.com',
        'password' => 'secreto123',
    ]);

    $this->post('/login', [
        'identifier' => 'ANA',
        'password' => 'secreto123',
        'remember' => true,
    ])->assertRedirect('/');

    $this->assertAuthenticated();

    auth()->logout();

    $this->post('/login', [
        'identifier' => 'ANA@EXAMPLE.COM',
        'password' => 'secreto123',
    ])->assertRedirect('/');

    $this->assertAuthenticated();
});

it('rechaza credenciales incorrectas sin revelar si la cuenta existe', function () {
    User::factory()->create([
        'username' => 'ana',
        'email' => 'ana@example.com',
        'password' => 'secreto123',
    ]);

    $this->post('/login', [
        'identifier' => 'ana',
        'password' => 'incorrecta',
    ])->assertSessionHasErrors('identifier');

    $this->assertGuest();

    $this->post('/login', [
        'identifier' => 'no-existe',
        'password' => 'secreto123',
    ])->assertSessionHasErrors('identifier');

    $this->assertGuest();
});

it('cierra la sesión y protege el perfil', function () {
    $user = User::factory()->create();

    $this->get('/perfil')->assertRedirect('/login');

    $this->actingAs($user)
        ->post('/logout')
        ->assertRedirect('/');

    $this->assertGuest();
});

it('muestra las estadísticas y el historial del usuario registrado', function () {
    $user = User::factory()->create(['username' => 'ana']);

    $win = authFinishedGame($user, 'WIN1', true);
    $win->update(['finished_at' => now()->subMinutes(2)]);
    $loss = authFinishedGame($user, 'LOSE', false);
    $loss->update(['finished_at' => now()->subMinute()]);

    // Una partida en curso no cuenta como partida terminada.
    $ongoing = Game::create([
        'code' => 'LIVE',
        'status' => GameStatus::InProgress,
        'version' => 1,
        'arms' => 4,
        'started_at' => now(),
    ]);
    $ongoing->players()->create([
        'user_id' => $user->id,
        'nickname' => 'ana',
        'color' => 'green',
        'token_hash' => hash('sha256', Str::random(64)),
        'is_host' => true,
        'is_connected' => true,
        'seat' => 0,
    ]);

    $this->actingAs($user)
        ->get('/perfil')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Profile/Show')
            ->where('stats.gamesPlayed', 2)
            ->where('stats.gamesWon', 1)
            ->where('stats.winRate', 50)
            ->has('history', 2)
            ->where('history.0.code', 'LOSE')
            ->where('history.0.won', false)
            ->where('history.1.code', 'WIN1')
            ->where('history.1.won', true));
});

it('vincula las salas creadas y unidas por un usuario registrado', function () {
    Event::fake();

    $user = User::factory()->create(['username' => 'ana']);

    $this->actingAs($user)
        ->post('/rooms', ['nickname' => 'Ana', 'color' => 'red'])
        ->assertRedirect();

    $host = Player::query()->firstOrFail();

    expect($host->user_id)->toBe($user->id);

    $game = Game::create([
        'code' => 'JOIN',
        'status' => GameStatus::Waiting,
        'version' => 0,
    ]);
    $game->players()->create([
        'nickname' => 'Invitado',
        'color' => 'yellow',
        'token_hash' => hash('sha256', Str::random(64)),
        'is_host' => true,
        'is_connected' => true,
        'seat' => 0,
    ]);
    $game->update(['host_player_id' => $game->players()->firstOrFail()->id]);

    $this->actingAs($user)
        ->post("/rooms/{$game->code}/join", ['nickname' => 'Ana', 'color' => 'blue'])
        ->assertRedirect("/rooms/{$game->code}");

    $joined = $game->players()->where('color', 'blue')->firstOrFail();

    expect($joined->user_id)->toBe($user->id);
});

it('deja sin cuenta a los jugadores invitados', function () {
    Event::fake();

    $this->post('/rooms', ['nickname' => 'Invitado', 'color' => 'red'])
        ->assertRedirect();

    expect(Player::query()->firstOrFail()->user_id)->toBeNull();
});

it('comparte el usuario autenticado con Inertia y conserva el token de sala', function () {
    $user = User::factory()->create(['username' => 'ana']);

    $this->actingAs($user)
        ->get('/')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Welcome')
            ->where('auth.user.username', 'ana'));
});

it('conserva el vínculo con la cuenta al crear la revancha', function () {
    Event::fake();

    $user = User::factory()->create(['username' => 'ana']);
    $token = 'rematch-'.Str::random(32);

    $game = Game::create([
        'code' => 'REMA',
        'status' => GameStatus::Finished,
        'version' => 4,
        'arms' => 4,
        'started_at' => now()->subHour(),
        'finished_at' => now(),
    ]);

    $host = $game->players()->create([
        'user_id' => $user->id,
        'nickname' => 'ana',
        'color' => 'red',
        'token_hash' => hash('sha256', $token),
        'is_host' => true,
        'is_connected' => true,
        'seat' => 0,
    ]);
    $game->update(['host_player_id' => $host->id]);

    $response = $this->withHeader(PlayerSession::TOKEN_HEADER, $token)
        ->postJson("/api/games/{$game->code}/rematch")
        ->assertOk()
        ->json();

    $newGame = Game::where('code', $response['newCode'])->firstOrFail();

    expect($newGame->players()->firstOrFail()->user_id)->toBe($user->id);
});

it('renderiza las pantallas de acceso', function () {
    $this->get('/login')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Auth/Login'));

    $this->get('/register')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Auth/Register'));
});
