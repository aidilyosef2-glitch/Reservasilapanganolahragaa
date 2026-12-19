import nodemailer from 'nodemailer';

export function isEmailDeliveryConfigured(environment = process.env) {
    const hasCompleteAuthentication = Boolean(environment.MAIL_USERNAME && environment.MAIL_PASSWORD)
        || (!environment.MAIL_USERNAME && !environment.MAIL_PASSWORD);
    const hasFrontendUrl = Boolean(environment.FRONTEND_URL)
        || environment.NODE_ENV !== 'production';

    return Boolean(environment.MAIL_HOST && environment.MAIL_FROM_ADDRESS)
        && hasCompleteAuthentication
        && hasFrontendUrl;
}

export async function sendVerificationEmail({ email, name, token }, environment = process.env) {
    if (!isEmailDeliveryConfigured(environment)) {
        throw new Error('Pengiriman email belum dikonfigurasi.');
    }

    const port = Number(environment.MAIL_PORT || 587);
    if (!Number.isInteger(port) || port < 1 || port > 65535) {
        throw new Error('Port SMTP tidak valid.');
    }

    const frontendUrl = environment.FRONTEND_URL || 'http://localhost:5173';
    const verificationUrl = new URL('/', frontendUrl);
    verificationUrl.searchParams.set('verify', token);

    const transporter = nodemailer.createTransport({
        host: environment.MAIL_HOST,
        port,
        secure: port === 465 || ['smtps', 'ssl'].includes(environment.MAIL_SCHEME),
        auth: environment.MAIL_USERNAME
            ? { user: environment.MAIL_USERNAME, pass: environment.MAIL_PASSWORD }
            : undefined,
    });

    await transporter.sendMail({
        from: {
            name: environment.MAIL_FROM_NAME || 'Sistem Reservasi Lapangan',
            address: environment.MAIL_FROM_ADDRESS,
        },
        to: email,
        subject: 'Verifikasi akun Sistem Reservasi Lapangan',
        text: [
            `Halo ${name},`,
            '',
            'Klik tautan berikut untuk memverifikasi email akun Anda:',
            verificationUrl.toString(),
            '',
            'Tautan berlaku selama 24 jam. Jika Anda tidak membuat akun ini, abaikan email ini.',
        ].join('\n'),
    });
}
