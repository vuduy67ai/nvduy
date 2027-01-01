<?php
declare(strict_types=1);
$github = trim(profile_val($profile,'github_url'));
$signature = rtrim(profile_val($profile,'logo_text','nvduy'),'.') ?: 'nvduy';
$hasMail = trim(profile_val($profile,'email')) !== '';
?>
</main>
<footer id="lien-he" class="end81 no-print">
  <div class="container">
    <div class="foot-grid">
      <div class="invitation">
        <h2>Cùng trao đổi<br><span>với mình nhé.</span></h2>
        <p>Bạn có ý tưởng cho một dự án hoặc muốn góp ý về bài viết? Mình rất muốn nghe thêm.</p>
        <div class="contact-actions">
          <?php if ($hasMail): ?>
            <a class="action81 solid" data-email-action="mailto" href="#lien-he">Gửi email <span aria-hidden="true">↗</span></a>
            <a class="action81" data-email-action="mailto-text" href="#lien-he">Liên hệ</a>
          <?php else: ?>
            <a class="action81 solid" href="<?= e(url('gioi-thieu')) ?>">Về mình <span aria-hidden="true">↗</span></a>
          <?php endif; ?>
        </div>
      </div>
      <nav class="foot-menu" aria-label="Điều hướng cuối trang">
        <div>
          <h3>Khám phá</h3>
          <?php foreach (array_slice($navItems,0,4) as $item): ?>
            <a href="<?= e($item['href']) ?>"><?= e($item['label']) ?><span aria-hidden="true">↗</span></a>
          <?php endforeach; ?>
        </div>
        <div>
          <h3>Hồ sơ</h3>
          <?php foreach (array_slice($navItems,4) as $item): ?>
            <a href="<?= e($item['href']) ?>"><?= e($item['label']) ?><span aria-hidden="true">↗</span></a>
          <?php endforeach; ?>
          <a href="<?= e(url('').'#ky-nang') ?>">Kỹ năng<span aria-hidden="true">↗</span></a>
        </div>
        <?php if ($github!=='' || $hasMail): ?>
          <div>
            <h3>Kết nối</h3>
            <?php if ($github!==''): ?><a href="<?= e(safe_href($github)) ?>" target="_blank" rel="noopener noreferrer">GitHub<span aria-hidden="true">↗</span></a><?php endif; ?>
            <?php if ($hasMail): ?><a href="#lien-he" data-email-action="mailto">Email<span aria-hidden="true">↗</span></a><?php endif; ?>
          </div>
        <?php endif; ?>
      </nav>
      <div class="foot-signature" aria-hidden="true" style="--letters:<?= max(6,mb_strlen($signature)+1) ?>"><?php foreach (mb_str_split($signature.'.') as $n=>$letter): ?><span style="--order:<?= $n ?>"><?= e($letter) ?></span><?php endforeach; ?></div>
    </div>
    <div class="credits81">
      <span>© <?= date('Y') ?> <?= e(profile_val($profile,'name')) ?> <span class="by89">Thiết kế và lập trình bởi Duy</span></span>
      <span class="local-time" hidden>Việt Nam · <time></time></span>
      <button type="button" id="backToTopBtn">Lên đầu trang <span aria-hidden="true">↑</span></button>
    </div>
  </div>
</footer>
<?php if ($ogType === 'article' || $enableMath): ?>
<script defer src="<?= e(asset('js/reader.89f.min.js')) ?>"></script>
<?php endif; ?>
<script defer src="<?= e(asset('js/site.89r3.min.js')) ?>"></script>
</body></html>
