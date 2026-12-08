<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<!DOCTYPE html>
<html lang="en" dir="<?php echo is_rtl() ? 'rtl' : 'ltr'; ?>">

<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="user-scalable=no, width=device-width, initial-scale=1, maximum-scale=1">
    <title>
        <?php echo e(get_option('companyname')); ?> - <?php echo _l('admin_auth_login_heading'); ?>
    </title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <?php echo app_compile_css('admin-auth'); ?>
    <style>
    body,
    html {
        font-size: 16px;
    }

    body>* {
        font-size: 14px;
    }

    body {
        font-family: "Inter", sans-serif;
        color: #475569;
        margin: 0;
        padding: 0;
        background: #f8fafc;
        min-height: 100vh;
    }

    .company-logo {
        padding: 25px 10px;
        display: block;
    }

    .company-logo img {
        margin: 0 auto;
        display: block;
        max-width: 200px;
    }

    .authentication-form-wrapper {
        min-height: 100vh;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 0;
        width: 100vw;
        margin-left: calc(-50vw + 50%);
    }

    .auth-container {
        display: flex;
        width: 100%;
        min-height: 100vh;
        background: white;
    }

    .auth-left {
        flex: 1;
        background: linear-gradient(135deg, #1e40af 0%, #3b82f6 100%);
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 4rem;
        color: white;
        position: relative;
        overflow: hidden;
    }

    .auth-left::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><circle cx="50" cy="50" r="40" fill="none" stroke="rgba(255,255,255,0.1)" stroke-width="2"/></svg>');
        background-size: 200px;
        opacity: 0.3;
    }

    .auth-left-content {
        max-width: 450px;
        position: relative;
        z-index: 1;
    }

    .auth-left .company-logo {
        padding: 0 0 3rem 0;
        text-align: center;
    }

    .auth-left .company-logo img {
        filter: brightness(0) invert(1);
        max-width: 180px;
    }

    .auth-heading {
        font-size: 3rem;
        font-weight: 800;
        margin-bottom: 1rem;
        letter-spacing: -0.02em;
        line-height: 1.1;
    }

    .auth-subheading {
        font-size: 1.25rem;
        opacity: 0.95;
        margin-bottom: 3.5rem;
        line-height: 1.7;
        font-weight: 400;
    }

    .auth-features {
        display: flex;
        flex-direction: column;
        gap: 1.75rem;
    }

    .auth-feature {
        display: flex;
        align-items: center;
        gap: 1.25rem;
    }

    .auth-feature-icon {
        width: 40px;
        height: 40px;
        background: rgba(255, 255, 255, 0.25);
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 700;
        font-size: 1.1rem;
        flex-shrink: 0;
        backdrop-filter: blur(10px);
    }

    .auth-feature-text {
        font-size: 1.1rem;
        font-weight: 500;
        letter-spacing: 0.01em;
    }

    .auth-right {
        flex: 1;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 4rem;
        background: #f8fafc;
    }

    .authentication-form-wrapper .tw-bg-white {
        background: white;
        padding: 3.5rem 3rem;
        border-radius: 1.5rem;
        box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.15), 0 12px 24px -4px rgba(0, 0, 0, 0.1);
        border: 1px solid rgba(226, 232, 240, 0.8);
        width: 100%;
        max-width: 420px;
    }

    .authentication-form-wrapper .form-group label {
        color: #334155;
        font-weight: 500;
    }

    .authentication-form-wrapper .form-control {
        border: 1px solid #cbd5e1;
        border-radius: 0.5rem;
        padding: 0.75rem 1rem;
        transition: all 0.2s;
    }

    .authentication-form-wrapper .form-control:focus {
        border-color: #3b82f6;
        box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
        outline: none;
    }

    .authentication-form-wrapper a.text-muted {
        color: #2563eb;
        font-weight: 500;
        font-size: 0.875rem;
    }

    .authentication-form-wrapper a.text-muted:hover {
        color: #1d4ed8;
    }

    .authentication-form-wrapper .checkbox label {
        color: #475569;
    }

    .authentication-form-wrapper .btn-primary {
        background: #2563eb;
        border-color: #2563eb;
        padding: 0.75rem 1rem;
        border-radius: 0.5rem;
        font-weight: 600;
        box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        transition: all 0.2s;
    }

    .authentication-form-wrapper .btn-primary:hover {
        background: #1d4ed8;
        border-color: #1d4ed8;
        box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
    }

    .password-input-wrapper {
        position: relative;
    }

    .password-input-wrapper .form-control {
        padding-right: 3rem;
    }

    .password-toggle {
        position: absolute;
        right: 0.75rem;
        top: 50%;
        transform: translateY(-50%);
        background: none;
        border: none;
        color: #64748b;
        cursor: pointer;
        padding: 0.5rem;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: color 0.2s;
    }

    .password-toggle:hover {
        color: #3b82f6;
    }

    .password-toggle:focus {
        outline: none;
    }

    @media (max-width: 1024px) {
        .authentication-form-wrapper {
            margin-left: 0;
            width: 100%;
        }

        .auth-container {
            flex-direction: column;
        }

        .auth-left {
            padding: 3rem 2rem;
            min-height: auto;
            min-height: 40vh;
        }

        .auth-left .company-logo {
            padding: 0 0 2rem 0;
        }

        .auth-heading {
            font-size: 2.5rem;
        }

        .auth-subheading {
            font-size: 1.1rem;
            margin-bottom: 2.5rem;
        }

        .auth-right {
            padding: 3rem 2rem;
        }

        .authentication-form-wrapper .tw-bg-white {
            padding: 2.5rem 2rem;
            max-width: 100%;
        }
    }

    @media (max-width: 640px) {
        .auth-left {
            padding: 2rem 1.5rem;
            min-height: 35vh;
        }

        .auth-heading {
            font-size: 2rem;
        }

        .auth-subheading {
            font-size: 1rem;
            margin-bottom: 2rem;
        }

        .auth-features {
            gap: 1.25rem;
        }

        .auth-feature-icon {
            width: 36px;
            height: 36px;
            font-size: 1rem;
        }

        .auth-feature-text {
            font-size: 1rem;
        }

        .auth-right {
            padding: 2rem 1.5rem;
        }

        .authentication-form-wrapper .tw-bg-white {
            padding: 2rem 1.5rem;
            border-radius: 1rem;
        }
    }

    @media screen and (max-height: 575px),
    screen and (min-width: 992px) and (max-width:1199px) {

        #rc-imageselect,
        .g-recaptcha {
            transform: scale(0.83);
            -webkit-transform: scale(0.83);
            transform-origin: 0 0;
            -webkit-transform-origin: 0 0;
        }
    }
    </style>
    <?php if (show_recaptcha()) { ?>
    <script src='https://www.google.com/recaptcha/api.js'></script>
    <?php } ?>
    <?php if (file_exists(FCPATH . 'assets/css/custom.css')) { ?>
    <link href="<?php echo base_url('assets/css/custom.css'); ?>" rel="stylesheet" id="custom-css">
    <?php } ?>
    <?php hooks()->do_action('app_admin_authentication_head'); ?>
</head>