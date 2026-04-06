
/**
 * 360° Product Gallery — WoodMart / Swiper
 * Stable frontend + sortable backend
 * FIXED: prev-arrow navigation back to 360° slide + thumbnail click sync
 */

add_action('init', function () {

    if (class_exists('ZDN_360_WOODMART')) {
        return;
    }

    class ZDN_360_WOODMART {

        const META_KEY = '_zdn_360_ids';

        public function __construct() {
            add_action('add_meta_boxes', array($this, 'meta_box'));
            add_action('save_post_product', array($this, 'save'));
            add_action('admin_enqueue_scripts', array($this, 'admin_assets'));
            add_action('wp_footer', array($this, 'frontend'), 20);
        }

        /* =========================================================
           BACKEND — meta box
        ========================================================= */

        public function meta_box() {
            add_meta_box(
                'zdn360',
                '360° Degree Images',
                array($this, 'render'),
                'product',
                'side',
                'low'
            );
        }

        public function render($post) {
            $ids = get_post_meta($post->ID, self::META_KEY, true);
            $ids = is_array($ids) ? array_filter(array_map('intval', $ids)) : array();

            wp_nonce_field('zdn_nonce', 'zdn_nonce');
            ?>
            <input type="hidden" id="zdn_ids" name="zdn_ids" value="<?php echo esc_attr(implode(',', $ids)); ?>">

            <p style="margin:0 0 8px;">
                <button type="button" class="button" id="zdn_upload" style="width:100%;margin-bottom:4px;">+ Upload 360° Images</button>
                <button type="button" class="button" id="zdn_clear" style="width:100%;">Clear All</button>
            </p>

            <div id="zdn_preview" style="display:flex;gap:6px;flex-wrap:wrap;min-height:30px;">
                <?php
                foreach ($ids as $id) {
                    $img = wp_get_attachment_image_url((int) $id, 'thumbnail');
                    if (!$img) {
                        continue;
                    }

                    $title = get_the_title($id);
                    ?>
                    <div class="zdn360-item" data-id="<?php echo esc_attr($id); ?>" style="width:60px;text-align:center;cursor:move;">
                        <img
                            src="<?php echo esc_url($img); ?>"
                            class="zdn360-admin-thumb"
                            style="width:60px;height:60px;object-fit:cover;border-radius:3px;"
                        >
                        <div style="font-size:10px;line-height:1.2;margin-top:2px;word-break:break-word;">
                            <?php echo esc_html($title); ?>
                        </div>
                    </div>
                    <?php
                }
                ?>
            </div>

            <p style="margin:8px 0 0;font-size:11px;color:#757575;">
                Upload frames in rotation order, or drag thumbnails to reorder.
            </p>
            <?php
        }

        public function save($post_id) {
            if (
                !isset($_POST['zdn_nonce']) ||
                !wp_verify_nonce(
                    sanitize_text_field(wp_unslash($_POST['zdn_nonce'])),
                    'zdn_nonce'
                )
            ) {
                return;
            }

            if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
                return;
            }

            if (!current_user_can('edit_post', $post_id)) {
                return;
            }

            if (!empty($_POST['zdn_ids'])) {
                $raw_ids = sanitize_text_field(wp_unslash($_POST['zdn_ids']));
                $ids = array_filter(array_map('intval', explode(',', $raw_ids)));
                update_post_meta($post_id, self::META_KEY, array_values($ids));
            } else {
                delete_post_meta($post_id, self::META_KEY);
            }
        }

        public function admin_assets($hook) {
            if ($hook !== 'post.php' && $hook !== 'post-new.php') {
                return;
            }

            $screen = function_exists('get_current_screen') ? get_current_screen() : null;
            if (!$screen || $screen->post_type !== 'product') {
                return;
            }

            wp_enqueue_media();
            wp_enqueue_script('jquery-ui-sortable');

            wp_register_style('zdn360-admin-inline', false);
            wp_enqueue_style('zdn360-admin-inline');
            wp_add_inline_style(
                'zdn360-admin-inline',
                '#zdn_preview .zdn360-admin-thumb{transition:transform .12s ease,opacity .12s ease;}
                #zdn_preview .ui-sortable-helper{opacity:.9;transform:scale(1.06);box-shadow:0 4px 14px rgba(0,0,0,.18);}
                #zdn_preview .zdn360-placeholder{width:60px;height:60px;border:2px dashed #bcbcbc;border-radius:3px;background:#f8f8f8;box-sizing:border-box;}'
            );

            $script = <<<'JS'
jQuery(function($){
    var frame = null;

    function updateIDs() {
        var ids = [];

        $('#zdn_preview .zdn360-item').each(function(){
            var id = $(this).attr('data-id');
            if (id) {
                ids.push(id);
            }
        });

        $('#zdn_ids').val(ids.join(','));
    }

    function buildThumb(id, url, title) {
        return $('<div>', {
            'class': 'zdn360-item',
            'data-id': id,
            css: {
                width: '60px',
                textAlign: 'center',
                cursor: 'move'
            }
        }).append(
            $('<img>', {
                src: url,
                'class': 'zdn360-admin-thumb',
                css: {
                    width: '60px',
                    height: '60px',
                    objectFit: 'cover',
                    borderRadius: '3px'
                }
            }),
            $('<div>', {
                text: title || '',
                css: {
                    fontSize: '10px',
                    lineHeight: '1.2',
                    marginTop: '2px',
                    wordBreak: 'break-word'
                }
            })
        );
    }

    $('#zdn_upload').on('click', function(e){
        e.preventDefault();

        frame = wp.media({
            title: 'Select 360° Frames',
            multiple: true,
            library: { type: 'image' }
        });

        frame.on('select', function(){
            var selection = frame.state().get('selection');
            var $preview = $('#zdn_preview');

            $preview.empty();

            selection.each(function(att){
                var d = att.toJSON();
                var thumb = d.url;

                if (d.sizes && d.sizes.thumbnail && d.sizes.thumbnail.url) {
                    thumb = d.sizes.thumbnail.url;
                }

                $preview.append(buildThumb(d.id, thumb, d.title));
            });

            updateIDs();
        });

        frame.open();
    });

    $('#zdn_clear').on('click', function(e){
        e.preventDefault();
        $('#zdn_ids').val('');
        $('#zdn_preview').empty();
    });

    $('#zdn_preview').sortable({
        items: '.zdn360-item',
        cursor: 'move',
        tolerance: 'pointer',
        distance: 4,
        placeholder: 'zdn360-placeholder',
        forcePlaceholderSize: true,
        start: function(e, ui){
            ui.placeholder.width(ui.item.outerWidth());
            ui.placeholder.height(ui.item.outerHeight());
        },
        update: function(){
            updateIDs();
        }
    });
});
JS;

            wp_add_inline_script('jquery-ui-sortable', $script);
        }

        /* =========================================================
           FRONTEND — fixed arrow + thumbnail logic
        ========================================================= */

        public function frontend() {

            if (!function_exists('is_product') || !is_product()) {
                return;
            }

            $product_id = get_queried_object_id();
            if (!$product_id) {
                return;
            }

            $ids = get_post_meta($product_id, self::META_KEY, true);
            $ids = is_array($ids) ? array_filter(array_map('intval', $ids)) : array();

            if (count($ids) < 2) {
                return;
            }

            $frames = array();
            foreach ($ids as $id) {
                $url = wp_get_attachment_image_url((int) $id, 'full');
                if ($url) {
                    $frames[] = esc_url($url);
                }
            }

            if (count($frames) < 2) {
                return;
            }

            $thumb_url = esc_url(wp_get_attachment_image_url((int) $ids[0], 'woocommerce_thumbnail'));
            ?>
            <script>
            (function(){

                var FRAMES    = <?php echo wp_json_encode($frames); ?>;
                var THUMB_URL = <?php echo wp_json_encode($thumb_url); ?>;

                var GIF_URL = 'https://belltentshop.dzimarktraining.com/wp-content/uploads/2026/04/xr_cursor.gif';
                var SVG_URL = 'https://belltentshop.dzimarktraining.com/wp-content/uploads/2026/04/360.svg';

                function disableSwiperDrag(swiper) {
                    if (!swiper) {
                        return;
                    }
                    swiper.allowTouchMove = false;
                    swiper.allowSlideNext = false;
                    swiper.allowSlidePrev = false;
                }

                function enableSwiperDrag(swiper) {
                    if (!swiper) {
                        return;
                    }
                    swiper.allowTouchMove = true;
                    swiper.allowSlideNext = true;
                    swiper.allowSlidePrev = true;
                }

                function createSlide() {

                    var item = document.createElement('div');
                    item.className = 'wd-carousel-item zdn360-slide';
                    item.setAttribute('role', 'group');
                    item.setAttribute('aria-label', '1 / *');

                    item.innerHTML = [
                        '<div class="zdn360-wrap" style="',
                            'position:relative;',
                            'width:100%;',
                            'background:#f5f5f5;',
                            'overflow:hidden;',
                            'cursor:grab;',
                            'touch-action:none;',
                            'user-select:none;',
                            '-webkit-user-select:none;',
                        '">',

                            '<img src="' + FRAMES[0] + '" class="zdn360-img" style="',
                                'width:100%;height:100%;',
                                'object-fit:contain;',
                                'display:block;',
                                '-webkit-user-drag:none;',
                                'user-select:none;',
                                '-webkit-user-select:none;',
                                'pointer-events:none;',
                            '">',

                            '<img class="zdn360-cursor" src="' + GIF_URL + '" style="',
                                'position:absolute;top:50%;left:50%;',
                                'transform:translate(-50%,-50%);',
                                'width:40px;height:40px;object-fit:contain;',
                                'filter:brightness(0);',
                                'opacity:1;transition:opacity 0.5s ease;',
                                'pointer-events:none;z-index:4;',
                            '">',

                            '<img src="' + SVG_URL + '" class="zdn360-badge" style="',
                                'position:absolute;bottom:15%;left:50%;',
                                'transform:translateX(-50%);',
                                'height:32px;width:auto;',
                                'pointer-events:none;z-index:5;',
                            '">',

                        '</div>'
                    ].join('');

                    var img = item.querySelector('.zdn360-img');
                    var wrap = item.querySelector('.zdn360-wrap');
                    var cursor = item.querySelector('.zdn360-cursor');

                    var frameIdx = 0;
                    var dragging = false;
                    var startX = 0;
                    var cursorGone = false;

                    function hideCursor() {
                        if (cursorGone || !cursor) {
                            return;
                        }

                        cursorGone = true;
                        cursor.style.opacity = '0';

                        setTimeout(function() {
                            if (cursor && cursor.parentNode) {
                                cursor.parentNode.removeChild(cursor);
                            }
                        }, 550);
                    }

                  function setFrame(n) {
    frameIdx = ((Math.round(n) % FRAMES.length) + FRAMES.length) % FRAMES.length;
    img.src = FRAMES[frameIdx];
}

                    wrap.addEventListener('mousedown', function(e) {
                        e.preventDefault();
                        e.stopImmediatePropagation();

                        dragging = true;
                        startX = e.clientX;
                        wrap.style.cursor = 'grabbing';

                        if (window.zdnSwiper) {
                            disableSwiperDrag(window.zdnSwiper);
                        }
                    });

                    document.addEventListener('mousemove', function(e) {
                        if (!dragging) {
                            return;
                        }

                        e.preventDefault();

						 var dx = e.clientX - startX;
						var sensitivity = 12; // 🔥 smaller = faster

						var steps = dx / sensitivity;

						if (Math.abs(steps) >= 0.5) {
							hideCursor();
							setFrame(frameIdx - steps);
							startX = e.clientX;
						}
                    });

                    document.addEventListener('mouseup', function() {
                        if (!dragging) {
                            return;
                        }

                        dragging = false;
                        wrap.style.cursor = 'grab';

                        if (window.zdnSwiper) {
                            disableSwiperDrag(window.zdnSwiper);
                        }
                    });

                    wrap.addEventListener('touchstart', function(e) {
                        e.preventDefault();
                        e.stopImmediatePropagation();

                        dragging = true;
                        startX = e.touches[0].clientX;

                        if (window.zdnSwiper) {
                            disableSwiperDrag(window.zdnSwiper);
                        }
                    }, { passive: false });

                    wrap.addEventListener('touchmove', function(e) {
                        if (!dragging) {
                            return;
                        }

                        e.preventDefault();
                        e.stopImmediatePropagation();

							   var dx = e.touches[0].clientX - startX;
							var sensitivity = 25;

							var steps = dx / sensitivity;

							if (Math.abs(steps) >= 0.5) {
								hideCursor();
								setFrame(frameIdx - steps);
								startX = e.touches[0].clientX;
}
                    }, { passive: false });

                    wrap.addEventListener('touchend', function(e) {
                        e.preventDefault();
                        e.stopImmediatePropagation();

                        dragging = false;

                        if (window.zdnSwiper) {
                            disableSwiperDrag(window.zdnSwiper);
                        }
                    }, { passive: false });

                    wrap.addEventListener('dragstart', function(e) {
                        e.preventDefault();
                    });

                    return item;
                }

                function createThumb() {
                    var item = document.createElement('div');
                    item.className = 'wd-carousel-item zdn360-thumb-item wd-slide-visible wd-full-visible';
                    item.setAttribute('role', 'group');
                    item.style.cursor = 'pointer';
                    item.innerHTML = '<img src="' + THUMB_URL + '" style="width:100%;height:100%;object-fit:cover;display:block;" alt="360° View" draggable="false">';
                    return item;
                }

                function syncThumbActive(thumbWrap, index) {
                    if (!thumbWrap) {
                        return;
                    }

                    var items = thumbWrap.querySelectorAll('.wd-carousel-item');

                    items.forEach(function(t){
                        t.classList.remove('wd-thumb-active');
                    });

                    if (items[index]) {
                        items[index].classList.add('wd-thumb-active');
                    }
                }

                function inject() {

                    var mainWrap = document.querySelector('.wd-gallery-images .wd-carousel-wrap');
                    if (!mainWrap) {
                        return false;
                    }

                    if (mainWrap.querySelector('.zdn360-slide')) {
                        return true;
                    }

                    var slide = createSlide();
                    mainWrap.insertBefore(slide, mainWrap.firstChild);

                    var thumbWrap = document.querySelector('.wd-gallery-thumb .wd-carousel-wrap');
                    var thumb = null;

                    if (thumbWrap) {
                        thumb = createThumb();
                        thumbWrap.insertBefore(thumb, thumbWrap.firstChild);
                    }

                    var mainInner = document.querySelector('.wd-gallery-images .wd-carousel');
                    var thumbInner = document.querySelector('.wd-gallery-thumb .wd-carousel');

                    var swiperTries = 0;
                    var swiperTimer = setInterval(function() {

                        if (!mainInner || !mainInner.swiper) {
                            if (swiperTries++ > 30) {
                                clearInterval(swiperTimer);
                            }
                            return;
                        }

                        clearInterval(swiperTimer);

                        var swiper = mainInner.swiper;
                        var thumbSwiper = (thumbInner && thumbInner.swiper) ? thumbInner.swiper : null;

                        window.zdnSwiper = swiper;

                        swiper.update();

                        setTimeout(function(){
                            swiper.slideTo(0, 0);
                            disableSwiperDrag(swiper);
                            syncThumbActive(thumbWrap, 0);
                        }, 60);

                        swiper.on('slideChange', function() {
                            if (swiper.activeIndex === 0) {
                                disableSwiperDrag(swiper);
                            } else {
                                enableSwiperDrag(swiper);
                            }

                            syncThumbActive(thumbWrap, swiper.activeIndex);
                        });

                        // ── 360° thumbnail click → go to slide 0 ──────────────
                        if (thumb) {
                            thumb.addEventListener('click', function(e) {
                                e.preventDefault();
                                swiper.slideTo(0);
                                disableSwiperDrag(swiper);
                                syncThumbActive(thumbWrap, 0);
                            });
                        }

                        // ── Native product thumbnails → correct index (offset +1) ──
                        // We query AFTER inject so the 360° thumb is already in the DOM.
                        // Each native thumb sits at visual position i+1 in the thumb strip,
                        // and matches swiper slide index i+1 in the main carousel.
                        if (thumbWrap) {
                            var nativeThumbs = thumbWrap.querySelectorAll('.wd-carousel-item:not(.zdn360-thumb-item)');
                            nativeThumbs.forEach(function(t, i) {
                                t.addEventListener('click', function(e) {
                                    e.preventDefault();
                                    var targetIndex = i + 1; // +1 because slide 0 is the 360° slide
                                    enableSwiperDrag(swiper);
                                    swiper.slideTo(targetIndex);
                                    syncThumbActive(thumbWrap, targetIndex);
                                });
                            });
                        }

                        // ── Clone arrows to strip Swiper's own listeners ──────
                        // Swiper registers its own click handlers on the arrow buttons.
                        // Because allowSlidePrev is false (we locked it for the 360° slide),
                        // Swiper's handler blocks our slideTo() call.
                        // Solution: replace each button with a fresh clone (no old listeners),
                        // then attach only our controlled handler.
                        var prevBtn = document.querySelector('.wd-gallery-images .wd-btn-arrow.wd-prev');
                        var nextBtn = document.querySelector('.wd-gallery-images .wd-btn-arrow.wd-next');

                        if (prevBtn) {
                            var prevClone = prevBtn.cloneNode(true);
                            prevBtn.parentNode.replaceChild(prevClone, prevBtn);

                            prevClone.addEventListener('click', function(e) {
                                e.preventDefault();
                                e.stopImmediatePropagation();

                                var current = swiper.activeIndex;

                                // Already on the 360° slide — nothing further left
                                if (current === 0) {
                                    return;
                                }

                                var target = current - 1;

                                // Temporarily unlock so slideTo() is not blocked,
                                // then re-lock after the transition if landing on slide 0
                                enableSwiperDrag(swiper);
                                swiper.slideTo(target);
                                syncThumbActive(thumbWrap, target);

                                if (target === 0) {
                                    // Re-lock once Swiper finishes the transition
                                    swiper.once('transitionEnd', function() {
                                        disableSwiperDrag(swiper);
                                    });
                                }
                            });
                        }

                        // ── NEXT arrow ─────────────────────────────────────────
                        if (nextBtn) {
                            var nextClone = nextBtn.cloneNode(true);
                            nextBtn.parentNode.replaceChild(nextClone, nextBtn);

                            nextClone.addEventListener('click', function(e) {
                                e.preventDefault();
                                e.stopImmediatePropagation();

                                var current = swiper.activeIndex;
                                var total   = swiper.slides.length;
                                var target  = current + 1;

                                if (target >= total) {
                                    target = total - 1;
                                }

                                enableSwiperDrag(swiper);
                                swiper.slideTo(target);
                                syncThumbActive(thumbWrap, target);
                            });
                        }

                        if (thumbSwiper) {
                            thumbSwiper.update();
                        }

                    }, 300);

                    return true;
                }

                var tries = 0;
                var timer = setInterval(function() {
                    if (inject() || tries++ > 20) {
                        clearInterval(timer);
                    }
                }, 400);

            })();
            </script>
            <?php
        }
    }

    new ZDN_360_WOODMART();
});