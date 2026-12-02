<?php

it('renders the admin login without accessibility issues', function () {
    visit('/admin/login')->assertSee('Melden Sie sich an.');
    assertAccessible('/admin/login');
});
