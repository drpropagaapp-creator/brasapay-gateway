<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\NormalizedEmail;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RegistrationEmailAliasTest extends TestCase
{
    private function seedUsers(): void
    {
        User::query()->create([
            'name' => 'Admin',
            'email' => 'dono.plataforma@gmail.com',
            'password' => Hash::make('password'),
            'role' => User::ROLE_PLATFORM_ADMIN,
            'tenant_id' => null,
        ]);
        User::query()->create([
            'name' => 'Primeira conta',
            'email' => 'fulano@gmail.com',
            'password' => Hash::make('password'),
            'role' => User::ROLE_INFOPRODUTOR,
        ]);
    }

    private function payload(string $email): array
    {
        return [
            'person_type' => 'pf',
            'name' => 'Vendedor Teste',
            'email' => $email,
            'phone' => '11999998888',
            'birth_date' => '1990-05-15',
            'document' => '52998224725',
            'company_name' => null,
            'legal_representative_cpf' => null,
            'address_zip' => '01310100',
            'address_street' => 'Av Paulista',
            'address_number' => '1000',
            'address_complement' => '',
            'address_neighborhood' => 'Bela Vista',
            'address_city' => 'São Paulo',
            'address_state' => 'SP',
            'monthly_revenue_range' => 'up_to_10k',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'accept_terms_privacy' => '1',
        ];
    }

    public function test_canonical_strips_plus_tag_and_gmail_dots(): void
    {
        $this->assertSame('fulano@gmail.com', NormalizedEmail::canonical('Fu.La.No+kyc143@GoogleMail.com'));
        $this->assertSame('fulano@empresa.com.br', NormalizedEmail::canonical('fulano+x@empresa.com.br'));
        // Fora do Gmail, ponto faz parte do endereço.
        $this->assertSame('fu.lano@empresa.com.br', NormalizedEmail::canonical('fu.lano@empresa.com.br'));
    }

    public function test_cadastro_rejects_plus_alias_of_existing_account(): void
    {
        $this->seedUsers();

        $this->post('/cadastro', $this->payload('fulano+kyc144@gmail.com'))
            ->assertSessionHasErrors('email');

        $this->assertFalse(User::query()->where('email', 'fulano+kyc144@gmail.com')->exists());
    }

    public function test_cadastro_rejects_gmail_dot_variant_of_existing_account(): void
    {
        $this->seedUsers();

        $this->post('/cadastro', $this->payload('f.u.l.a.n.o@gmail.com'))
            ->assertSessionHasErrors('email');
    }

    public function test_cadastro_rejects_alias_of_platform_admin(): void
    {
        $this->seedUsers();

        $this->post('/cadastro', $this->payload('donoplataforma+x@gmail.com'))
            ->assertSessionHasErrors('email');
    }

    public function test_validar_email_reports_alias_as_unavailable(): void
    {
        $this->seedUsers();

        $this->postJson('/cadastro/validar-email', ['email' => 'fulano+novo@gmail.com'])
            ->assertOk()
            ->assertJson(['available' => false]);

        $this->postJson('/cadastro/validar-email', ['email' => 'outra.pessoa@gmail.com'])
            ->assertOk()
            ->assertJson(['available' => true]);
    }

    public function test_cadastro_with_new_mailbox_still_works(): void
    {
        $this->seedUsers();

        $this->post('/cadastro', $this->payload('ciclano@gmail.com'))
            ->assertSessionHasNoErrors();

        $this->assertTrue(User::query()->where('email', 'ciclano@gmail.com')->exists());
    }
}
