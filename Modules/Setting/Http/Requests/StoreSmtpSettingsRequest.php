<?php

namespace Modules\Setting\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Setting\Support\EnvFileWriter;

/**
 * Các giá trị này được ghi thẳng vào file .env nên phải kiểm tra chặt (không xuống dòng, không
 * nháy, không ký tự điều khiển) để không thể chèn thêm biến môi trường khác.
 */
class StoreSmtpSettingsRequest extends FormRequest
{
    private const NO_CONTROL_CHARS = '/[\x00-\x1F\x7F]/';

    /**
     * Không khoảng trắng, nháy, backslash, backtick, dấu $ hay ký tự điều khiển.
     */
    private const PLAIN_TOKEN = '/\A[^\x00-\x20\x7F"\'\\\\`$]+\z/';

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'mail_mailer'       => ['required', 'string', Rule::in(['smtp', 'sendmail', 'log', 'array', 'ses', 'mailgun', 'postmark'])],
            'mail_host'         => ['required', 'string', 'max:255', 'regex:/\A[A-Za-z0-9](?:[A-Za-z0-9.-]*[A-Za-z0-9])?\z/'],
            'mail_port'         => ['required', 'integer', 'between:1,65535'],
            'mail_username'     => ['nullable', 'string', 'max:255', 'regex:' . self::PLAIN_TOKEN],
            'mail_password'     => [
                'nullable',
                'string',
                'max:255',
                'not_regex:' . self::NO_CONTROL_CHARS,
                static function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_string($value) && !EnvFileWriter::isWritableValue($value)) {
                        $fail('Mật khẩu SMTP không được đồng thời chứa dấu nháy đơn và chuỗi "${".');
                    }
                },
            ],
            'mail_encryption'   => ['nullable', 'string', Rule::in(['tls', 'ssl'])],
            'mail_from_address' => ['nullable', 'email', 'max:255', 'regex:' . self::PLAIN_TOKEN],
            'mail_from_name'    => ['required', 'string', 'max:100', 'not_regex:' . self::NO_CONTROL_CHARS],
        ];
    }

    public function messages()
    {
        return [
            'mail_mailer.in' => 'Trình gửi thư không hợp lệ (smtp, sendmail, log, array, ses, mailgun, postmark).',
            'mail_host.regex' => 'Máy chủ SMTP chỉ gồm chữ, số, dấu chấm và gạch ngang.',
            'mail_port.between' => 'Cổng SMTP phải từ 1 đến 65535.',
            'mail_username.regex' => 'Tài khoản SMTP không được chứa khoảng trắng, dấu nháy, \\, ` hoặc $.',
            'mail_password.not_regex' => 'Mật khẩu SMTP không được chứa ký tự xuống dòng hoặc ký tự điều khiển.',
            'mail_encryption.in' => 'Chuẩn mã hóa chỉ được là tls, ssl hoặc để trống.',
            'mail_from_address.regex' => 'Email người gửi không hợp lệ.',
            'mail_from_name.not_regex' => 'Tên người gửi không được chứa ký tự xuống dòng hoặc ký tự điều khiển.',
        ];
    }

    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return Gate::allows('access_settings');
    }
}
