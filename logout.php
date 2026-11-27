<?php
require_once "auth.php";
logout_user();
redirect("login.php");
