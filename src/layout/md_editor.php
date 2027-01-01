<?php declare(strict_types=1); ?>
      <!-- SOẠN THẢO MARKDOWN + XEM TRƯỚC -->
      <section class="admin-panel">
        <div class="md-editor-head">
          <div class="md-tabs" role="tablist">
            <button type="button" class="md-tab-btn active admin-btn-icon" data-md-tab="write"><?= ev_icon('edit', 14) ?><span>Soạn Markdown</span></button>
            <button
              type="button"
              class="md-tab-btn"
              data-md-tab="preview"
              data-preview-url="<?= e(url('admin/preview.php')) ?>"
              data-csrf="<?= e(csrf_token()) ?>"
            ><span class="admin-btn-icon"><?= ev_icon('eye', 14) ?><span>Xem trước thật</span></span></button>
          </div>
          <div style="display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
            <span id="draftSaveStatus" class="muted" style="font-size:0.78rem;"></span>
            <span id="mdWordStat" class="muted" style="font-size:0.8rem;">0 từ · ~1 phút đọc</span>
          </div>
        </div>

        <div id="mdWritePane">
          <div class="md-toolbar" aria-label="Công cụ định dạng Markdown">
            <button type="button" class="md-tool-btn" data-md-insert="h2" title="Tiêu đề mục chính (tự tạo Mục lục)">H2</button>
            <button type="button" class="md-tool-btn" data-md-insert="h3" title="Tiêu đề phụ">H3</button>
            <button type="button" class="md-tool-btn" data-md-insert="bold" title="In đậm"><strong>B</strong></button>
            <button type="button" class="md-tool-btn" data-md-insert="italic" title="In nghiêng"><em>I</em></button>
            <button type="button" class="md-tool-btn" data-md-insert="code" title="Mã nội tuyến">`code`</button>
            <button type="button" class="md-tool-btn" data-md-insert="python" title="Khối code Python">Python</button>
            <button type="button" class="md-tool-btn" data-md-insert="output" title="Khối kết quả Output">Output</button>
            <button type="button" class="md-tool-btn" data-md-insert="math" title="Công thức toán học KaTeX">Σ KaTeX</button>
            <button type="button" class="md-tool-btn" data-md-insert="chart" title="Biểu đồ cột SVG">Biểu đồ</button>
            <button type="button" class="md-tool-btn" data-md-insert="table" title="Bảng Markdown">Bảng</button>
            <button type="button" class="md-tool-btn" data-md-insert="quote" title="Hộp ghi chú">Ghi chú</button>
            <button type="button" class="md-tool-btn" data-md-insert="link" title="Chèn liên kết">Link</button>
            <button type="button" class="md-tool-btn" data-md-insert="image" title="Chèn ảnh">Ảnh</button>
          </div>

          <textarea
            id="postContent"
            name="content"
            rows="18"
            class="form-control md-textarea"
            required
            placeholder="## 1. Đặt vấn đề&#10;&#10;Viết nội dung bài viết bằng Markdown ở đây...&#10;&#10;```python&#10;import pandas as pd&#10;```"
          ><?= e($form['content']) ?></textarea>

          <div class="form-help">
            Mẹo: Dùng <code>## Tiêu đề</code> để tự động tạo <strong>Mục lục nhanh</strong> cho bài viết.
            Mọi mã HTML thô đều được thoát an toàn (chống XSS).
          </div>
        </div>

        <div id="mdPreviewPane" class="md-preview-box" hidden>
          <p class="muted">Đang tải bản xem trước...</p>
        </div>
      </section>
