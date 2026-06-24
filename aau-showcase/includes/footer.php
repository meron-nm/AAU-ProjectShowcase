</div>
<footer>
    <p><strong>Addis Ababa University</strong> &mdash; Department of Computer Science &mdash; Digital Project Showcase &copy; <?php echo date("Y"); ?></p>
</footer>
<script src="js/validation.js"></script>
<script>
document.getElementById('themeToggle').addEventListener('click', function(){
    var html = document.documentElement;
    var next = html.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
    html.setAttribute('data-theme', next);
    localStorage.setItem('aau-theme', next);
});
</script>
</body>
</html>