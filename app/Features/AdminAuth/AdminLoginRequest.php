<?php

namespace App\Features\AdminAuth;

use App\Features\Login\LoginRequest;

// Reuse credential validation and email normalization without accepting a browser role.
class AdminLoginRequest extends LoginRequest {}
