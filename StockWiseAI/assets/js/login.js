document.querySelectorAll('.demo-account').forEach(function (b) {
  b.addEventListener('click', function () {
    document.getElementById('email').value = b.dataset.email;
    document.getElementById('password').value = b.dataset.pass;
    document.getElementById('password').focus();
  });
});
