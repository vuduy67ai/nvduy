(function () {
  "use strict";

  function getTheme() {
    return document.documentElement.getAttribute("data-theme") || "dark";
  }

  function syncThemeBtn(theme) {
    const meta=document.querySelector('meta[name="theme-color"]');
    if(meta)meta.content=theme==='dark'?'#0a0a0a':'#f4f4f4';
    document.querySelectorAll("[data-theme-toggle]").forEach(function (btn) {
      btn.setAttribute("aria-label", theme === "dark" ? "Chuyển sang chế độ sáng" : "Chuyển sang chế độ tối");
      btn.setAttribute("title", theme === "dark" ? "Chế độ sáng" : "Chế độ tối");
    });
  }

  function setTheme(next) {
    document.documentElement.classList.add("theme-transitioning");
    document.documentElement.setAttribute("data-theme", next);
    try {
      localStorage.setItem("vuduy_theme", next);
    } catch (e) {}
    syncThemeBtn(next);

    setTimeout(function () {
      document.documentElement.classList.remove("theme-transitioning");
    }, 360);
  }

  // Chuyển chuỗi tiếng Việt có dấu thành slug URL không dấu
  function toSlugVi(str) {
    return String(str || "")
      .toLowerCase()
      .normalize("NFD")
      .replace(/[\u0300-\u036f]/g, "")
      .replace(/đ/g, "d")
      .replace(/[^a-z0-9]+/g, "-")
      .replace(/^-+|-+$/g, "")
      .replace(/-+/g, "-");
  }

  // Chèn văn bản vào vị trí con trỏ trong textarea
  function insertAtCursor(textarea, before, after, placeholder) {
    if (!textarea) return;
    var start = textarea.selectionStart || 0;
    var end = textarea.selectionEnd || 0;
    var val = textarea.value;
    var selected = val.slice(start, end) || placeholder || "";
    var inserted = before + selected + (after || "");

    textarea.value = val.slice(0, start) + inserted + val.slice(end);
    textarea.focus();
    var cursorStart = start + before.length;
    var cursorEnd = cursorStart + selected.length;
    textarea.setSelectionRange(cursorStart, cursorEnd);
    textarea.dispatchEvent(new Event("input"));
  }

  function copyText(text, btn) {
    var done = function () {
      if (!btn) return;
      var old = btn.textContent;
      btn.textContent = "Đã chép ✓";
      setTimeout(function () {
        btn.textContent = old;
      }, 1500);
    };

    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done).catch(function () {
        fallbackCopy(text, done);
      });
    } else {
      fallbackCopy(text, done);
    }
  }

  function fallbackCopy(text, onDone) {
    var ta = document.createElement("textarea");
    ta.value = text;
    ta.style.position = "fixed";
    ta.style.opacity = "0";
    document.body.appendChild(ta);
    ta.select();
    try {
      document.execCommand("copy");
      if (onDone) onDone();
    } catch (e) {}
    document.body.removeChild(ta);
  }

  document.addEventListener("DOMContentLoaded", function () {
    syncThemeBtn(getTheme());

    document.querySelectorAll("[data-theme-toggle]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        setTheme(getTheme() === "dark" ? "light" : "dark");
      });
    });

    // Đóng / mở Sidebar trên điện thoại
    var sidebar = document.getElementById("adminSidebar");
    var backdrop = document.getElementById("adminBackdrop");
    var menuBtn = document.getElementById("adminMenuBtn");

    function closeSidebar() {
      if (sidebar) sidebar.classList.remove("open");
      if (backdrop) backdrop.classList.remove("open");
    }

    if (menuBtn && sidebar) {
      menuBtn.addEventListener("click", function () {
        sidebar.classList.toggle("open");
        if (backdrop) backdrop.classList.toggle("open");
      });
    }
    if (backdrop) {
      backdrop.addEventListener("click", closeSidebar);
    }

    // Hiện / Ẩn mật khẩu
    document.querySelectorAll("[data-toggle-password]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        var targetId = btn.getAttribute("data-toggle-password");
        var input = document.getElementById(targetId);
        if (!input) return;
        var isHidden = input.type === "password";
        input.type = isHidden ? "text" : "password";
        btn.textContent = isHidden ? "Ẩn" : "Hiện";
      });
    });

    // Xác nhận trước khi xóa
    document.querySelectorAll("form[data-confirm]").forEach(function (form) {
      form.addEventListener("submit", function (ev) {
        var msg = form.getAttribute("data-confirm") || "Bạn chắc chắn muốn thực hiện thao tác này?";
        if (!window.confirm(msg)) {
          ev.preventDefault();
        }
      });
    });

    // Tự động tạo slug cho bài viết
    var postTitle = document.getElementById("postTitle");
    var postSlug = document.getElementById("postSlug");
    var genSlugBtn = document.getElementById("genSlugBtn");

    if (postTitle && postSlug) {
      postSlug.addEventListener("input", function () {
        postSlug.setAttribute("data-auto-slug", "0");
      });
      postTitle.addEventListener("input", function () {
        if (postSlug.getAttribute("data-auto-slug") === "1") {
          postSlug.value = toSlugVi(postTitle.value);
        }
      });
      if (genSlugBtn) {
        genSlugBtn.addEventListener("click", function () {
          postSlug.value = toSlugVi(postTitle.value);
          postSlug.setAttribute("data-auto-slug", "0");
        });
      }
    }

    // Tự động tạo slug cho danh mục
    document.querySelectorAll("input[data-slug-source]").forEach(function (slugInput) {
      var src = document.getElementById(slugInput.getAttribute("data-slug-source"));
      if (!src) return;
      slugInput.addEventListener("input", function () {
        slugInput.setAttribute("data-auto-slug", "0");
      });
      src.addEventListener("input", function () {
        if (slugInput.getAttribute("data-auto-slug") === "1") {
          slugInput.value = toSlugVi(src.value);
        }
      });
    });

    // Trình soạn thảo Markdown + đếm từ + xem trước
    var mdTextarea = document.getElementById("postContent");
    var mdStat = document.getElementById("mdWordStat");
    var writePane = document.getElementById("mdWritePane");
    var previewPane = document.getElementById("mdPreviewPane");

    function updateWordStat() {
      if (!mdTextarea || !mdStat) return;
      var plain = mdTextarea.value
        .replace(/```[\s\S]*?```/g, " ")
        .replace(/[#*`>\-\[\]\(\)|_]/g, " ")
        .trim();
      var words = plain ? plain.split(/\s+/).length : 0;
      var mins = Math.max(1, Math.ceil(words / 200));
      mdStat.textContent = words + " từ · ~" + mins + " phút đọc";
    }

    if (mdTextarea) {
      updateWordStat();
      mdTextarea.addEventListener("input", updateWordStat);
    }

    var snippets = {
      h2: ["\n## ", "\n", "Tiêu đề mục chính"],
      h3: ["\n### ", "\n", "Tiêu đề mục nhỏ"],
      bold: ["**", "**", "chữ in đậm"],
      italic: ["*", "*", "chữ in nghiêng"],
      code: ["`", "`", "lenh_python"],
      python: ["\n```python\n", "\n```\n", "import pandas as pd\ndf = pd.read_csv('data.csv')\nprint(df.head())"],
      output: ["\n```output\n", "\n```\n", "Kết quả in ra màn hình..."],
      math: ["\n$$\n", "\n$$\n", "J(\\theta) = \\frac{1}{2m} \\sum_{i=1}^{m} (h_\\theta(x^{(i)}) - y^{(i)})^2"],
      chart: [
        "\n```chart\n",
        "\n```\n",
        '{\n  "title": "Biểu đồ ví dụ",\n  "unit": "triệu đ",\n  "labels": ["T1", "T2", "T3", "T4"],\n  "values": [12, 19, 15, 24]\n}'
      ],
      table: [
        "\n| Cột 1 | Cột 2 | Cột 3 |\n| --- | --- | --- |\n| Giá trị 1 | Giá trị 2 | Giá trị 3 |\n",
        "",
        ""
      ],
      quote: ["\n> ", "\n", "Ghi chú quan trọng cho người đọc..."],
      link: ["[", "](https://example.com)", "Tên liên kết"],
      image: ["![", "](/nvduy/public/uploads/ten-anh.png)", "Mô tả ảnh"]
    };

    document.querySelectorAll("[data-md-insert]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        var key = btn.getAttribute("data-md-insert");
        var spec = snippets[key];
        if (spec && mdTextarea) {
          insertAtCursor(mdTextarea, spec[0], spec[1], spec[2]);
        }
      });
    });

    // Chèn cú pháp tệp đính kèm trực tiếp vào Markdown textarea
    document.querySelectorAll("[data-insert-md]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        if (!mdTextarea) return;
        var snippet = btn.getAttribute("data-insert-md") || "";
        // Nếu đang ở tab Xem trước thì chuyển lại tab Soạn thảo
        var writeTab = document.querySelector('[data-md-tab="write"]');
        if (writeTab) writeTab.click();
        insertAtCursor(mdTextarea, "\n" + snippet + "\n", "", "");
        mdTextarea.scrollIntoView({ behavior: "smooth", block: "center" });
      });
    });

    // Sao chép cú pháp Markdown vào clipboard
    document.querySelectorAll("[data-copy-text]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        var text = btn.getAttribute("data-copy-text") || "";
        copyText(text, btn);
      });
    });

    // Chuyển tab Soạn thảo / Xem trước thật
    var tabBtns = document.querySelectorAll("[data-md-tab]");
    tabBtns.forEach(function (btn) {
      btn.addEventListener("click", function () {
        var mode = btn.getAttribute("data-md-tab");
        tabBtns.forEach(function (b) {
          b.classList.toggle("active", b === btn);
        });

        if (mode === "write") {
          if (writePane) writePane.hidden = false;
          if (previewPane) previewPane.hidden = true;
          return;
        }

        if (writePane) writePane.hidden = true;
        if (previewPane) {
          previewPane.hidden = false;
          previewPane.innerHTML = '<p class="muted">Đang dựng bản xem trước...</p>';
        }

        var previewUrl = btn.getAttribute("data-preview-url");
        var csrf = btn.getAttribute("data-csrf") || "";
        var body = new URLSearchParams();
        body.append("csrf_token", csrf);
        body.append("content", mdTextarea ? mdTextarea.value : "");

        fetch(previewUrl, {
          method: "POST",
          headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
          body: body.toString(),
          credentials: "same-origin"
        })
          .then(function (r) {
            return r.json();
          })
          .then(function (data) {
            if (!previewPane) return;
            if (data && data.ok) {
              previewPane.innerHTML = data.html;
              if (typeof window.renderMathInElement === "function") {
                window.renderMathInElement(previewPane, {
                  delimiters: [
                    { left: "$$", right: "$$", display: true },
                    { left: "$", right: "$", display: false }
                  ],
                  throwOnError: false
                });
              }
              previewPane.querySelectorAll("[data-copy-code]").forEach(function (cBtn) {
                cBtn.addEventListener("click", function () {
                  var card = cBtn.closest(".code-card");
                  var codeEl = card ? card.querySelector("pre code") : null;
                  if (codeEl) copyText(codeEl.textContent || "", cBtn);
                });
              });
            } else {
              previewPane.innerHTML =
                '<div class="alert alert-error">' +
                ((data && data.message) || "Không thể tạo bản xem trước.") +
                "</div>";
            }
          })
          .catch(function () {
            if (previewPane) {
              previewPane.innerHTML =
                '<div class="alert alert-error">Lỗi kết nối khi dựng bản xem trước.</div>';
            }
          });
      });
    });

    // Bước 5: Thêm / Xóa dòng động (Kỹ năng, Kinh nghiệm, Chặng đường, Chuỗi bài)
    document.querySelectorAll("[data-repeater-add]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        var listId = btn.getAttribute("data-repeater-add");
        var tplId = btn.getAttribute("data-repeater-tpl");
        var list = document.getElementById(listId);
        var tpl = document.getElementById(tplId);
        if (!list || !tpl) return;
        var clone = tpl.content.cloneNode(true);
        list.appendChild(clone);
        var lastItem = list.lastElementChild;
        if (lastItem) {
          lastItem.scrollIntoView({ behavior: "smooth", block: "nearest" });
          var firstInput = lastItem.querySelector("input, textarea, select");
          if (firstInput) firstInput.focus();
        }
      });
    });

    document.addEventListener("click", function (ev) {
      var removeBtn = ev.target.closest("[data-repeater-remove]");
      if (!removeBtn) return;
      var item = removeBtn.closest(".repeater-item");
      if (item) {
        item.remove();
      }
    });

    // Nút điền nhanh ngày hôm nay (dd/mm/yyyy) cho CV
    document.querySelectorAll("[data-fill-today]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        var input = document.getElementById(btn.getAttribute("data-fill-today"));
        if (!input) return;
        var now = new Date();
        var dd = String(now.getDate()).padStart(2, "0");
        var mm = String(now.getMonth() + 1).padStart(2, "0");
        var yyyy = now.getFullYear();
        input.value = dd + "/" + mm + "/" + yyyy;
      });
    });

    // Tự động lưu nháp bài viết trên trình duyệt (localStorage)
    var editorForm = document.getElementById("postEditorForm");
    if (editorForm) {
      var draftKey = editorForm.getAttribute("data-draft-key") || "nvduy_post_draft_new";
      var banner = document.getElementById("draftRestoreBanner");
      var bannerText = document.getElementById("draftRestoreText");
      var restoreBtn = document.getElementById("restoreDraftBtn");
      var discardBtn = document.getElementById("discardDraftBtn");
      var statusEl = document.getElementById("draftSaveStatus");

      var fieldIds = [
        "postTitle", "postSlug", "postSummary", "postContent",
        "postCategory", "postSeries", "postSeriesOrder", "postReadTime"
      ];

      function readFormSnapshot() {
        var snap = { savedAt: Date.now() };
        fieldIds.forEach(function (id) {
          var el = document.getElementById(id);
          if (el) snap[id] = el.value;
        });
        return snap;
      }

      // Nếu vừa lưu thành công lên MySQL (có thông báo alert-success) -> dọn sạch nháp tạm
      if (document.querySelector(".alert-success")) {
        try {
          localStorage.removeItem(draftKey);
          localStorage.removeItem("nvduy_post_draft_new");
        } catch (e) {}
      } else {
        try {
          var rawDraft = localStorage.getItem(draftKey);
          if (rawDraft) {
            var parsed = JSON.parse(rawDraft);
            var cur = readFormSnapshot();
            var hasDiff =
              (parsed.postContent && parsed.postContent !== cur.postContent) ||
              (parsed.postTitle && parsed.postTitle !== cur.postTitle) ||
              (parsed.postSummary && parsed.postSummary !== cur.postSummary);

            if (hasDiff && banner) {
              var dt = new Date(parsed.savedAt || Date.now());
              var timeStr =
                String(dt.getHours()).padStart(2, "0") + ":" +
                String(dt.getMinutes()).padStart(2, "0") + " " +
                String(dt.getDate()).padStart(2, "0") + "/" +
                String(dt.getMonth() + 1).padStart(2, "0") + "/" +
                dt.getFullYear();

              if (bannerText) {
                bannerText.textContent = "Phát hiện bản nháp tự động lưu trên trình duyệt lúc " + timeStr + ".";
              }
              banner.hidden = false;
              banner.style.display = "flex";

              if (restoreBtn) {
                restoreBtn.addEventListener("click", function () {
                  fieldIds.forEach(function (id) {
                    var el = document.getElementById(id);
                    if (el && typeof parsed[id] === "string") {
                      el.value = parsed[id];
                    }
                  });
                  updateWordStat();
                  banner.hidden = true;
                  banner.style.display = "none";
                  if (statusEl) statusEl.textContent = "Đã khôi phục bản nháp ✓";
                });
              }

              if (discardBtn) {
                discardBtn.addEventListener("click", function () {
                  try { localStorage.removeItem(draftKey); } catch (e) {}
                  banner.hidden = true;
                  banner.style.display = "none";
                });
              }
            }
          }
        } catch (e) {}
      }

      var saveTimer = null;
      function scheduleDraftSave() {
        clearTimeout(saveTimer);
        saveTimer = setTimeout(function () {
          try {
            var snap = readFormSnapshot();
            if (!snap.postTitle && !snap.postContent && !snap.postSummary) return;
            localStorage.setItem(draftKey, JSON.stringify(snap));
            if (statusEl) {
              var now = new Date();
              statusEl.textContent =
                "Đã lưu nháp lúc " +
                String(now.getHours()).padStart(2, "0") + ":" +
                String(now.getMinutes()).padStart(2, "0");
            }
          } catch (e) {}
        }, 800);
      }

      fieldIds.forEach(function (id) {
        var el = document.getElementById(id);
        if (el) {
          el.addEventListener("input", scheduleDraftSave);
          el.addEventListener("change", scheduleDraftSave);
        }
      });
    }
  });
})();
