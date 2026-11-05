<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * La ricerca di /admin/users cercava la frase intera come un blocco unico:
 * "paola mac" non trovava "Paola Macchioni" se nel nome c'era uno spazio doppio
 * o non separabile (che l'HTML mostra come uno spazio solo), e "macchioni
 * paola" non trovava niente. Adesso ogni parola deve comparire in almeno un
 * campo, in qualunque ordine.
 */
class AdminUserSearchTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $user = User::create([
            'name'                => 'Backoffice Admin',
            'email'               => 'bo-admin-' . Str::random(6) . '@test.test',
            'password'            => 'secret123',
            'account_holder_type' => 'private',
            'company_id'          => null,
            'is_active'           => true,
            'is_super_admin'      => true,
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }

    private function utente(string $name, string $email): User
    {
        $user = User::create([
            'name'                => $name,
            'email'               => $email,
            'password'            => 'secret123',
            'account_holder_type' => 'private',
            'is_active'           => true,
            'is_super_admin'      => false,
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }

    private function cerca(string $q)
    {
        return $this->actingAs($this->admin())->get(route('admin.users.index', ['q' => $q]));
    }

    public function test_nome_e_cognome_parziali_trovano_l_utente(): void
    {
        $this->utente('Paola Macchioni', 'p.macchioni@hotmail.test');
        $this->utente('Mario Rossi', 'mario.rossi@test.test');

        $this->cerca('paola mac')->assertOk()
            ->assertSee('p.macchioni@hotmail.test')
            ->assertDontSee('mario.rossi@test.test');
    }

    public function test_l_ordine_delle_parole_non_conta(): void
    {
        $this->utente('Paola Macchioni', 'p.macchioni@hotmail.test');

        $this->cerca('macchioni paola')->assertOk()->assertSee('p.macchioni@hotmail.test');
    }

    public function test_spazio_doppio_o_non_separabile_nel_nome_non_nasconde_l_utente(): void
    {
        $this->utente('Paola  Macchioni', 'doppio@hotmail.test');
        $this->utente("Paola\u{00A0}Macchioni", 'nbsp@hotmail.test');

        $this->cerca('paola mac')->assertOk()
            ->assertSee('doppio@hotmail.test')
            ->assertSee('nbsp@hotmail.test');
    }

    public function test_tutte_le_parole_devono_corrispondere(): void
    {
        $this->utente('Paola Macchioni', 'p.macchioni@hotmail.test');

        $this->cerca('paola rossi')->assertOk()->assertDontSee('p.macchioni@hotmail.test');
    }

    public function test_una_sola_parola_funziona_come_prima(): void
    {
        $this->utente('Paola Macchioni', 'p.macchioni@hotmail.test');

        $this->cerca('macchioni')->assertOk()->assertSee('p.macchioni@hotmail.test');
        $this->cerca('hotmail')->assertOk()->assertSee('p.macchioni@hotmail.test');
    }
}
