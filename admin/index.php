<?php
/** 站点根入口：直接输出若依风格前端单页（配合 api.php 使用，无需任何重写规则） */
header('Content-Type: text/html; charset=utf-8');
include __DIR__ . '/static/index.html';
