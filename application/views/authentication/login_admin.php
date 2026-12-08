<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php $this->load->view('authentication/includes/head.php'); ?>

<body class="login_admin">

    <div class="authentication-form-wrapper">
        <div class="auth-container">
            <!-- Left Column - Info & Logo -->
            <div class="auth-left">
                <div class="auth-left-content">
                    <div class="company-logo">
                        <?php get_dark_company_logo(); ?>
                    </div>
                    <h2 class="auth-heading">
                        <?= _l('admin_auth_login_heading'); ?>
                    </h2>
                    <p class="auth-subheading">
                        <?= _l('welcome_back_sign_in'); ?>
                    </p>
                    <div class="auth-features">
                        <div class="auth-feature">
                            <div class="auth-feature-icon">✓</div>
                            <div class="auth-feature-text">Secure Login</div>
                        </div>
                        <div class="auth-feature">
                            <div class="auth-feature-icon">✓</div>
                            <div class="auth-feature-text">Fast Access</div>
                        </div>
                        <div class="auth-feature">
                            <div class="auth-feature-icon">✓</div>
                            <div class="auth-feature-text">24/7 Support</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Column - Login Form -->
            <div class="auth-right">
                <div class="tw-bg-white">

            <?php $this->load->view('authentication/includes/alerts'); ?>

            <?= form_open($this->uri->uri_string()); ?>

            <?= validation_errors('<div class="alert alert-danger text-center">', '</div>'); ?>

            <?php hooks()->do_action('after_admin_login_form_start'); ?>

            <div class="form-group">
                <label for="email" class="control-label">
                    <?= _l('admin_auth_login_email'); ?>
                </label>
                <input type="email" id="email" name="email" class="form-control" autofocus="1" placeholder="Enter your email">
            </div>

            <div class="form-group">
                <span class="tw-inline-flex tw-justify-between tw-items-end tw-w-full">
                    <label for="password" class="control-label">
                        <?= _l('admin_auth_login_password'); ?>
                    </label>
                    <a href="<?= admin_url('authentication/forgot_password'); ?>"
                        class="text-muted">
                        <?= _l('admin_auth_login_fp'); ?>
                    </a>
                </span>

                <div class="password-input-wrapper">
                    <input type="password" id="password" name="password" class="form-control" placeholder="Enter your password">
                    <button type="button" class="password-toggle" onclick="togglePassword()">
                        <i class="fa fa-eye" id="password-toggle-icon"></i>
                    </button>
                </div>
            </div>

            <?php if (show_recaptcha()) { ?>
            <div class="g-recaptcha tw-mb-4"
                data-sitekey="<?= get_option('recaptcha_site_key'); ?>">
            </div>
            <?php } ?>

            <div class="form-group">
                <div class="checkbox checkbox-inline">
                    <input type="checkbox" id="remember" name="remember">
                    <label for="remember">
                        <?= _l('admin_auth_login_remember_me'); ?></label>
                </div>
            </div>

            <div class="tw-mt-6">
                <button type="submit" class="btn btn-primary btn-block">
                    <?= _l('admin_auth_login_button'); ?>
                </button>
            </div>

            <?php hooks()->do_action('before_admin_login_form_close'); ?>

            <?= form_close(); ?>
                </div>
            </div>
        </div>
    </div>

    <script>
    function togglePassword() {
        var passwordInput = document.getElementById('password');
        var toggleIcon = document.getElementById('password-toggle-icon');

        if (passwordInput.type === 'password') {
            passwordInput.type = 'text';
            toggleIcon.classList.remove('fa-eye');
            toggleIcon.classList.add('fa-eye-slash');
        } else {
            passwordInput.type = 'password';
            toggleIcon.classList.remove('fa-eye-slash');
            toggleIcon.classList.add('fa-eye');
        }
    }
    </script>

</body>

</html>