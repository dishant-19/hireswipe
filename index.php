<?php
require_once __DIR__ . '/includes/bootstrap.php';
if (current_user()) redirect('swipe.php');
$pageTitle = 'Find your match';
$bodyClass = 'landing';
require __DIR__ . '/includes/header.php';
?>
<section class="hero">
  <span class="eyebrow">Jobs &amp; talent, one swipe apart</span>
  <h1>Swipe right on your <span class="grad">next job</span> or your <span class="grad">next hire</span></h1>
  <p class="lead">HireSwipe connects people looking for work with companies looking for talent. Like a profile, and if they like you back, it's a match, and you can start chatting right away.</p>
  <div class="hero-actions">
    <a class="btn btn-lg" href="register.php">Get started free</a>
    <a class="btn btn-ghost btn-lg" href="login.php">I already have an account</a>
  </div>
  <div class="scene" aria-hidden="true">
    <div class="scene-inner">
      <div class="floor"></div>
      <div class="halo halo-1"></div><div class="halo halo-2"></div>
      <div class="cube cube-1"><i></i><i></i><i></i><i></i><i></i><i></i></div>
      <div class="cube cube-2"><i></i><i></i><i></i><i></i><i></i><i></i></div>
      <div class="mini m1"><span class="avatar avatar-text">TN</span><div><strong>TechNova</strong><span class="muted small">PHP Developer</span></div></div>
      <div class="mini m2"><span class="avatar avatar-text">GF</span><div><strong>GreenLeaf Foods</strong><span class="muted small">92% fit</span></div></div>
      <div class="mini m3"><span class="avatar avatar-text">AS</span><div><strong>Aarav, 24</strong><span class="muted small">Junior Designer</span></div></div>
      <div class="orb orb-1"></div><div class="orb orb-2"></div>
      <div class="orbit"><span style="--k:0"></span><span style="--k:1"></span><span style="--k:2"></span></div>
      <div class="heart3d">♥</div>
    </div>
  </div>
</section>

<section class="steps">
  <div class="step tilt"><div class="step-n">1</div><h3>Create your profile</h3><p>Job seekers share their skills and expected salary. Companies share the role they want to fill.</p></div>
  <div class="step tilt"><div class="step-n">2</div><h3>Swipe</h3><p>Swipe right to like, left to pass. We show the best-fitting profiles first.</p></div>
  <div class="step tilt"><div class="step-n">3</div><h3>Match and chat</h3><p>When both sides like each other, a private chat opens so you can talk about the job.</p></div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
