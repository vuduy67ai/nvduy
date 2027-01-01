<?php
declare(strict_types=1);

// Gộp dấu tổ hợp và khoảng trắng như ô tìm kiếm trong trình duyệt.
function notebook_terms(string $text): string
{
    $plain = preg_replace('/\p{Mn}+/u', '', normalize_vn($text)) ?? '';
    return trim(preg_replace('/[^\p{L}\p{N}+#]+/u', ' ', $plain) ?? '');
}

function notebook_title(string $title): array
{
    $part = $translation = '';
    if (preg_match('/^(Chương\s+\d+(?:\s*[–—-]\s*Phần\s+\d+)?)\s*:\s*(.+)$/iu', $title, $parts)) {
        [, $part, $title] = $parts;
        if (preg_match('/^(.+?)\s+\(([A-Za-z][a-zA-Z -]{6,})\)$/u', $title, $parts)) {
            [, $title, $translation] = $parts;
        }
    }
    return [$part,$title,$translation];
}

// Dùng một mẫu gáy và bìa chung. Ảnh đặt ở Admin luôn có ưu tiên.
function notebook_cover(array $images, int $id, string $slug): void
{
    $art = media_pair($images,'series:'.$id);
    if ($art) {
        echo '<span class="volume85 custom85">'.media_html($art,'series82').'</span>';
        return;
    }
    $data = $slug === 'khai-pha-du-lieu-va-ung-dung';
    ?>
    <span class="volume85<?= $data?' data85':'' ?>" aria-hidden="true">
      <svg viewBox="0 0 120 120" fill="none" focusable="false">
        <g transform="translate(21 10) rotate(-9 39 50)" stroke-linejoin="round">
          <rect x="1" y="4" width="78" height="98" rx="5" fill="#10110f"/>
          <rect x="1" y="2" width="77" height="98" rx="5" fill="#fffef5" stroke="#121411" stroke-width=".8"/>
          <path d="M8 98.2h65" stroke="#777b70" stroke-width=".6"/>
          <rect x="0" y="-1" width="78" height="98" rx="4" fill="var(--paper85)"/>
          <path d="M8 -1h6v98H8z" fill="#14170b" opacity=".1"/>
          <path d="M14 0v96" stroke="#fff" opacity=".48"/>
          <path d="M5 8v81" stroke="#10120d" stroke-dasharray="2 7" stroke-linecap="round" stroke-width="3"/>
          <path d="M1 8v81" stroke="#161813" stroke-dasharray="1.5 7.5" stroke-width="9"/>
          <path d="M1 7.6v81" stroke="#fcfff3" stroke-dasharray=".7 8.3" stroke-width="8" opacity=".7"/>
          <g stroke="#151612" stroke-width="1.25">
            <path d="M22 12h14m-14 4h8M59 85h10"/>
            <path d="M22 83h17v3H22z" fill="#151612"/>
            <path d="M63 12h6m-3-3v6m-2-5 4 4m0-4-4 4"/>
            <?php if ($data): ?>
              <path d="M22 71V54h7v17zm11 0V42h7v29zm11 0V48h7v23zm11 0V36h7v35z" fill="#151612" stroke="none"/>
              <path d="m24 46 12-13 12 6 12-12 7 4" stroke-width="1.7"/>
              <path d="M65 27l3 5-6 1" stroke-width="1.7"/>
              <path d="M23 58h5m-5 4h5m-5 4h5m17-13h5m-5 4h5m-5 4h5m-5 4h5" stroke="var(--paper85)" stroke-width="1"/>
            <?php else: ?>
              <path d="M26 34 46 26 66 40 46 49 26 34 46 71 66 57 46 49 26 63 46 71 46 26 26 63M66 40l-20 31m0-45 20 31" stroke-width="1.2"/>
              <g fill="#151612"><circle cx="26" cy="34" r="3.8"/><circle cx="46" cy="26" r="3.8"/><circle cx="66" cy="40" r="3.8"/><circle cx="66" cy="57" r="3.8"/><circle cx="46" cy="71" r="3.8"/><circle cx="26" cy="63" r="3.8"/></g>
              <circle cx="46" cy="49" r="6" fill="var(--paper85)" stroke-width="2.1"/>
            <?php endif; ?>
          </g>
        </g>
      </svg>
    </span>
    <?php
}
