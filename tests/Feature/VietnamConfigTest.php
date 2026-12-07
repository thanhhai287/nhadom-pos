<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class VietnamConfigTest extends TestCase
{
    use RefreshDatabase;

    public function test_application_uses_vietnam_timezone_and_locale(): void
    {
        $this->assertSame('Asia/Ho_Chi_Minh', config('app.timezone'));
        $this->assertSame('vi', config('app.locale'));
        $this->assertSame('en', config('app.fallback_locale'));
        $this->assertSame('vi_VN', config('app.faker_locale'));
        $this->assertSame('Asia/Ho_Chi_Minh', now()->timezoneName);
        $this->assertSame('vi', Carbon::getLocale());
    }

    public function test_validation_returns_vietnamese_messages_and_attributes(): void
    {
        $validator = Validator::make(
            ['product_name' => '', 'paid_amount' => 'abc'],
            ['product_name' => 'required', 'paid_amount' => 'integer']
        );

        $this->assertTrue($validator->fails());
        $this->assertSame('Vui lòng nhập tên sản phẩm.', $validator->errors()->first('product_name'));
        $this->assertSame('Trường số tiền khách trả phải là một số nguyên.', $validator->errors()->first('paid_amount'));
    }

    public function test_login_form_returns_vietnamese_validation_and_auth_errors(): void
    {
        $emptyResponse = $this->from('/login')->post('/login', []);
        $emptyResponse->assertRedirect('/login');
        $emptyResponse->assertSessionHasErrors([
            'email' => 'Vui lòng nhập email.',
            'password' => 'Vui lòng nhập mật khẩu.',
        ]);

        User::factory()->create([
            'email' => 'staff@nhadom.local',
            'password' => Hash::make('correct-password'),
            'is_active' => 1,
        ]);

        $wrongResponse = $this->from('/login')->post('/login', [
            'email' => 'staff@nhadom.local',
            'password' => 'wrong-password',
        ]);
        $wrongResponse->assertRedirect('/login');
        $wrongResponse->assertSessionHasErrors([
            'email' => 'Thông tin đăng nhập không chính xác.',
        ]);
    }
}
