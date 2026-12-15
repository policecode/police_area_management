<?php
use Illuminate\Support\Facades\Auth;
use App\Http\Helpers\SettingHelpers;
$option = SettingHelpers::getInstance();
$user = Auth::user();

$affiliate;
switch (mt_rand(1, 2)) {
    case 1:
        $affiliate = $option->getOptionValue('affiliate_in_chapter_1');
        break;
    case 2:
        $affiliate = $option->getOptionValue('affiliate_in_chapter_2');
        break;
    default:
        $affiliate = $option->getOptionValue('affiliate_in_chapter_2');
        break;
}
?>
@extends('layouts.frontend_v1')
@section('head')
    <meta name="robots" content="none" />
    <meta name="googlebot" content="none">
    <link rel="stylesheet" href="{{ asset('assets/frontend/css/confirm.minb2fd.css?v=' . FVN_VERSION_LARAVEL) }}"
        type="text/css">
    <link rel="stylesheet" href="{{ asset('assets/frontend/scss/chapterdcb9.css?v=' . FVN_VERSION_LARAVEL) }}" type="text/css">
    <link rel="stylesheet"
        href="{{ asset('assets/tech5scomment/theme/css/emojionearea.minaf78.css?v=' . FVN_VERSION_LARAVEL) }}"
        type="text/css" />
    <link rel="stylesheet" href="{{ asset('assets/tech5scomment/theme/css/commentaf78.css?v=' . FVN_VERSION_LARAVEL) }}"
        type="text/css" />
    {{-- Nghe chương (TTS chạy trên máy người đọc). CSS viết tay vì file Tailwind đã build sẵn không có class mới --}}
    <style>
        [v-cloak] { display: none !important; }
        ::highlight(tts-reading) { background-color: rgba(255, 214, 102, 0.55); }
        .tts-launch { margin: 12px 0 4px; }
        .tts-btn { display: inline-flex; align-items: center; gap: 8px; border: 0; border-radius: 6px; padding: 8px 14px; font-size: 15px; cursor: pointer; }
        .tts-btn-primary { background: #128c7e; color: #fff; }
        .tts-btn-primary:hover { background: #0e6d62; }
        .tts-player { position: fixed; left: 50%; bottom: 12px; transform: translateX(-50%); width: min(640px, calc(100% - 16px)); z-index: 1000;
            background: #fff; color: #292e33; border: 1px solid #dcdcdc; border-radius: 10px; box-shadow: 0 6px 24px rgba(0, 0, 0, .18);
            padding: 10px 12px; font-family: Roboto, Arial, sans-serif; font-size: 14px; line-height: 1.4; }
        .tts-row { display: flex; align-items: flex-start; justify-content: space-between; gap: 8px; }
        .tts-title { font-weight: 600; color: #128c7e; }
        .tts-status { color: #607d8b; font-size: 13px; margin-top: 2px; }
        .tts-status.tts-error { color: #c62828; }
        .tts-progress { height: 6px; background: #e6e6e6; border-radius: 3px; margin-top: 8px; overflow: hidden; }
        .tts-progress > div { height: 100%; background: #128c7e; transition: width .2s; }
        .tts-controls { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin-top: 8px; }
        .tts-icon { width: 36px; height: 36px; border-radius: 50%; border: 1px solid #dcdcdc; background: #f7f7f7; color: #333;
            display: inline-flex; align-items: center; justify-content: center; cursor: pointer; flex-shrink: 0; }
        .tts-icon:disabled { opacity: .4; cursor: default; }
        .tts-icon.tts-main { width: 44px; height: 44px; background: #128c7e; border-color: #128c7e; color: #fff; font-size: 16px; }
        .tts-icon.tts-close { width: 28px; height: 28px; background: transparent; border: 0; color: #888; }
        .tts-select { height: 34px; border: 1px solid #dcdcdc; border-radius: 6px; padding: 0 6px; background: #fff; color: #333; }
        .tts-select.tts-voice { max-width: 180px; }
        .tts-check { display: inline-flex; align-items: center; gap: 4px; font-size: 13px; color: #555; }
    </style>
@endsection
@section('content')
    <script>
        var redirectToStory = '{{ $story['link'] }}';
        var apiUrlChapter =
            '{{ route('client.api.chaper', ['story_slug' => $story['slug'], 'chaper_slug' => $chaper['slug']]) }}';
    </script>

    <div id="app_chapter"
        :style="{
            backgroundColor: styles.backgroundColor,
            color: styles.color,
        }">
        <section class="py-4 read-stories">
            <div class="container chapter-content-container chapter-page-apply" style="">
                <div class="box-control py-3 flex justify-center">
                    <a href="{{ $link_prev }}" title="Chương trước"
                        class="btn btn-control xl:text-[1.25rem] text-white !rounded bg-[#128c7e] xl:py-2 xl:px-4 hover:bg-[#0e6d62] hover:text-white">
                        <i class="fa-solid fa-angle-left mr-2"></i>
                        <span class="sm:block" hidden>Chương trước</span>
                    </a>
                    <span @click="showToggle('chapter_top')"
                        class="btn show-chapter__list !rounded xl:py-2 xl:px-4 text-white bg-[#6c757d] mx-1 text-[1.25rem] cursor-pointer btn-show-list-chapter-page">
                        <i class="fa-solid fa-table-list"></i>
                    </span>
                    <a href="{{ $link_next }}" title="Chương tiếp"
                        class="btn btn-control xl:text-[1.25rem] text-white !rounded bg-[#128c7e] xl:py-2 xl:px-4 hover:bg-[#0e6d62] hover:text-white">
                        <span class="sm:block" hidden>Chương tiếp</span>
                        <i class="fa-solid fa-angle-right ml-2"></i>
                    </a>
                </div>

                <div class="justify-center" :class="{ 'flex': show.chapter_top }" hidden>
                    <select class="xl:py-2 xl:px-4 bg-[#128c7e] mx-1 py-2 text-white" onchange="location = this.value;">
                        @foreach ($chaper_list as $item)
                            <option
                                value="{{ route('client.chaper', ['story_slug' => $story['slug'], 'chaper_position' => $item['position']]) }}"
                                {{ $item['id'] == $chaper['id'] ? 'selected' : '' }}>{{ $item['name'] }}</option>
                        @endforeach
                    </select>
                </div>


                <div id="chapter-content_s" style="font-size:18px;line-height:24px;font-family:Roboto;">
                    <h1 class="chapter-title font-bold mb-2">{{ $chaper['name'] }}</h1>
                    <p class="info-detail mb-1">
                        <i class="fa-solid fa-book mr-1"></i> {{ ucwords($story['title']) }}
                    </p>
                    <p class="info-detail lg:">
                        <span class="mr-2 last:mr-0"><i
                                class="fa-solid fa-pen-to-square mr-1"></i>{{ ucwords($story['author_name']) }}</span>
                        <span class="mr-2 last:mr-0"><i class="fa-regular fa-file-word mr-1"></i>
                            {{ $chaper['content_length'] }} Chữ</span>
                        <span class="mr-2 last:mr-0"><i class="fa-solid fa-clock mr-1"></i>
                            {{ dateFormat($chaper['created_at']) }}</span>
                    </p>

                    {{-- Nghe chương: chỉ hiện khi nội dung đang được hiển thị (không phải khối affiliate) --}}
                    <div v-if="isAffiliate && !tts.open && (tts.modelOk || tts.speechOk)" v-cloak class="tts-launch">
                        <button type="button" class="tts-btn tts-btn-primary" @click="ttsOpen">
                            <i class="fa-solid fa-headphones"></i> Nghe chương
                        </button>
                    </div>

                    <div v-if="isAffiliate" ref="chapterContent"
                        :style="{
                            fontSize: styles.fontSize + 'px',
                            lineHeight: styles.lineHeight + 'px',
                            fontFamily: styles.fontFamily
                        }"
                        style="overflow-wrap: anywhere; word-break: break-word;"
                        v-html="chaper.content" class="s-content text-justify mt-4 published-content px-1">
                    </div>
                    {{-- affiliate --}}
                    <div v-else class="bg-[#f0f0f0] text-center">

                        {!! $affiliate['desc'] !!}
                        <p style="font-size: 16px;margin-bottom: 0.4rem;">
                            <a @click="affLinkClick" id="affLink" href="{{ $affiliate['link'] }}" target="_blank"
                                rel="noopener"><b>{{ $affiliate['link'] }}</b></a>
                        </p>
                        <p class="flex justify-center" style="font-size: 16px;margin-bottom: 0.4rem;">
                            <a @click="affLinkClick" href="{{ $affiliate['link'] }}" target="_blank" rel="noopener">
                                <img src="{{ asset($affiliate['banner']) }}" alt=""
                                    style="max-width: 410px; width: 100%;">
                            </a>
                        </p>
                        <h4 class="text-center text-primary" style="font-size: 20px;margin: 1rem 0;">Hahoangdaide xin chân
                            thành cảm ơn!</h4>
                    </div>
                    {{-- affiliate --}}

                </div>


            </div>
            <div class="container chapter-page-apply" style="">
                <template v-if="(chaper.money > 0) && !chaper.unlocked_content">
                    <div
                        class="lock flex justify-center my-2 relative before:absolute before:w-full before:h-[1px] before:bg-[#ccc] before:top-1/2 before:left-0 before:translate-y-1/2">
                        <span
                            class="lock-icon bg-white relative flex items-center justify-center w-9 h-9 rounded-full border border-solid border-[#ccc]"><i
                                class="fa-solid fa-lock"></i></span>
                    </div>
                    <div class="box-buy-chapter my-5">
                        <p class="title text-center lg:text-[1.5rem] text-[1.25rem] font-bold mb-3">
                            Cần @{{ chaper.money }} Linh Thạch để mở khóa chương này
                        </p>
                        <div class="flex flex-col mb-3 text-[1.125rem]">
                            <a @click="buyChapter" href="javascript:void(0)" title="Mở khóa chương"
                                class="btn btn-green !rounded mb-1 min-w-[200px] w-fit mx-auto unlock-chapter-btn"
                                data-chapter="297136">Mở khóa chương</a>

                            <a @click="showFormBuyCombo" href="javascript:void(0)" title="Mở Combo/Full"
                                class="btn btn-open !rounded text-white bg-[#f90] min-w-[200px] w-fit mx-auto mb-1 btn-unlock-all-chapter"><i
                                    class="fa-solid fa-gift mr-2"></i> Mở Combo/Full</a>
                            <a href="{{ route('member.payment.client') }}" title="Thêm Linh Thạch"
                                class="btn btn-green !rounded mb-1 min-w-[200px] w-fit mx-auto"><i
                                    class="fa-solid fa-crown mr-1"></i> Thêm Linh Thạch</a>
                        </div>
                    </div>
                </template>

                <div class="flex justify-between flex-wrap mt-6">
                    <p class="text-[#128c7e]">
                        Sưu Tầm, {{ dateFormat($chaper['created_at']) }}
                    </p>
                    <p class="text-[#128c7e]">Lượt xem: {{ $chaper['view'] }}</p>
                </div>
                <div class="box-control py-3 flex flex-wrap justify-center">
                    <a href="{{ $link_prev }}" title="Chương trước"
                        class="btn btn-control xl:text-[1.25rem] text-white !rounded bg-[#128c7e] xl:py-2 xl:px-4 hover:bg-[#0e6d62] hover:text-white">
                        <i class="fa-solid fa-angle-left mr-2"></i>
                        <span class="sm:block" hidden>Chương trước</span>
                    </a>
                    <span @click="showToggle('chapter_bottom')"
                        class="btn show-chapter__list !rounded xl:py-2 xl:px-4 text-white bg-[#6c757d] mx-1 text-[1.25rem] cursor-pointer btn-show-list-chapter-page">
                        <i class="fa-solid fa-table-list"></i>
                    </span>
                    <a href="{{ $link_next }}" title="Chương tiếp"
                        class="btn btn-control xl:text-[1.25rem] text-white !rounded bg-[#128c7e] xl:py-2 xl:px-4 hover:bg-[#0e6d62] hover:text-white">
                        <span class="sm:block" hidden>Chương tiếp</span>
                        <i class="fa-solid fa-angle-right ml-2"></i>
                    </a>
                </div>

                <div class="justify-center mb-4" :class="{ 'flex': show.chapter_bottom }" hidden>
                    <select class="xl:py-2 xl:px-4 bg-[#128c7e] mx-1 py-2 text-white" onchange="location = this.value;">
                        @foreach ($chaper_list as $item)
                            <option
                                value="{{ route('client.chaper', ['story_slug' => $story['slug'], 'chaper_position' => $item['position']]) }}"
                                {{ $item['id'] == $chaper['id'] ? 'selected' : '' }}>{{ $item['name'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="text-center">
                    <a @click="showFormReport" href="javascript:void(0)" title="Báo lỗi chương"
                        class="btn bg-[#f0ad4e] !text-white font-bold mr-2 last:mr-0 sm:min-w-[130px] mb-2">
                        <i class="fa-solid fa-triangle-exclamation mr-2"></i>Báo lỗi chương
                    </a>
                </div>
            </div>


        </section>

        <div v-if="loading" id="loader">
            <div class="sk-cube-grid">
                <div class="sk-cube sk-cube1"></div>
                <div class="sk-cube sk-cube2"></div>
                <div class="sk-cube sk-cube3"></div>
                <div class="sk-cube sk-cube4"></div>
                <div class="sk-cube sk-cube5"></div>
                <div class="sk-cube sk-cube6"></div>
                <div class="sk-cube sk-cube7"></div>
                <div class="sk-cube sk-cube8"></div>
                <div class="sk-cube sk-cube9"></div>
            </div>
        </div>

        <div ref="formReportChapter"
            class="fixed top-0 right-0 left-0 z-50 flex h-full w-full items-center justify-center overflow-hidden overflow-y-auto overflow-x-hidden bg-[#00000099] duration-500 md:inset-0 invisible pointer-events-none opacity-0">
            <div v-if="show_error_report" @click="show_error_report = false" class="fixed top-0 right-0 bottom-0 left-0">
            </div>
            <div
                class="popup-form md:max-w-[500px] bg-white relative mx-auto max-h-screen w-full max-w-[90%] overflow-y-auto rounded-md md:h-auto">
                <span @click="show_error_report = false"
                    class="close-modal bg-[#128c7e] rounded p-1 flex w-6 h-6 items-center justify-center cursor-pointer absolute top-4 right-4 z-[1]">
                    <img src="{{ asset('assets/images/close-modal.png') }}" alt="">
                </span>
                <p
                    class="font-medium text-center text-[#000] text-[1.3rem] p-4 border-b-[1px] border-solid border-[#ebebeb]">
                    Báo lỗi chương</p>
                <div id="report_chapter_error_form" class="form p-4 formValidation" accept-charset="utf8">

                    <p class="text-note text-[#607d8b] mb-2">Nhập mô tả lỗi: <b>@{{ itemDetail.content.length }}/500</b></p>
                    <textarea v-model="itemDetail.content"
                        class="form-control border border-solid border-[#ebebeb] bg-white rounded-md h-16 resize-none mb-2 w-full px-3 py-2"></textarea>
                    <span>Nội dung báo cáo không được quá 500 từ</span>
                    <button @click="sendReportChapter" id="report_chapter_error_btn" class="btn btn-green !rounded">Báo
                        cáo</button>
                </div>
            </div>
        </div>
        <div v-if="show_setting" @click="show_setting = false" class="fixed top-0 right-0 bottom-0 left-0"></div>
        <div class="chapter-action-box-wrapper">
            <div class="position-relative">
                <div class="setting-frontend font-bold" :class="{ 'active': show_setting }">
                    <p class="title-setting text-[1rem] lg:text-[1.25rem]">Cài đặt giao diện</p>
                    <div class="p-3">
                        <div class="flex justify-between items-center mb-8">
                            <p class="title-item text-[0.9375rem]">Cỡ chữ (<span
                                    class="preview-value">@{{ styles.fontSize }}</span>px):</p>
                            <input v-model="styles.fontSize" type="range" id="fontsize" min="12"
                                max="30" />
                        </div>
                        <div class="flex justify-between items-center mb-8">
                            <p class="title-item text-[0.9375rem]">Cách dòng (<span
                                    class="preview-value">@{{ styles.lineHeight }}</span>px):</p>
                            <input v-model="styles.lineHeight" type="range" id="lineheight" min="20"
                                max="50" />
                        </div>
                        <div class="flex justify-between items-center mb-8">
                            <p class="title-item text-[0.9375rem]">Font chữ :</p>
                            <select v-model="styles.fontFamily" id="fontfamily">
                                <option value="Roboto">Roboto</option>
                                <option value="Athiti">Athiti</option>
                                <option value="Tahoma">Tahoma</option>
                                <option value="Helvetica">Helvetica</option>
                                <option value="Courier New">Courier New</option>
                                <option value="Verdana">Verdana</option>
                                <option value="Arial">Arial</option>
                                <option value="Palatino Linotypeoption">Palatino Linotypeoption</option>
                                <option value="Times New Roman">Times New Roman</option>
                            </select>
                        </div>
                        <div class="flex justify-between items-center mb-6">
                            <p class="title-item text-[0.9375rem]">Kiểu nền</p>
                            <div class="flex gap-3 w-full">
                                <div @click="setStyles('#292e33', '#f0f0f0')" class="item-def-theme bg-[#f0f0f0]"></div>
                                <div @click="setStyles('#5b4636', '#eae4d3')" class="item-def-theme bg-[#eae4d3]"></div>
                                <div @click="setStyles('#b6babf', '#252c33')" class="item-def-theme bg-[#252c33]"></div>
                            </div>
                        </div>
                        <div class="flex justify-between items-center mb-2">
                            <p class="title-item text-[0.9375rem]">Màu chữ :</p>
                            <input v-model="styles.color" type="color" id="color" />
                        </div>
                        <div class="flex justify-between items-center">
                            <p class="title-item text-[0.9375rem]">Màu nền :</p>
                            <input v-model="styles.backgroundColor" type="color" id="bg" />
                        </div>
                        {{-- <label class="flex gap-2 items-center mt-6">
                            <p class="text-[0.9375rem]">Áp dụng màu nền cho toàn trang: </p>
                            <input type="checkbox" id="site_bg_apply" class="w-auto">
                        </label> --}}
                        <div class="mt-6 text-right">
                            <a @click="resetStyles" href="javascript:void(0)"
                                class="inline-block text-[1rem] !text-white !rounded bg-[#128c7e] py-2 px-4 hover:bg-[#0e6d62] mr-3"
                                title="Trở về mặc định">
                                <i class="fa-solid fa-repeat mr-2"></i>Reset
                            </a>
                            <a @click="show_setting = false" href="javascript:void(0)"
                                class="inline-block text-[1rem] !text-white !rounded bg-[#7c7c7c] py-2 px-4 hover:bg-[#4c4c4c]"
                                title="Trở về mặc định">
                                <i class="fa-regular fa-rectangle-xmark mr-2"></i>Đóng
                            </a>
                        </div>
                    </div>
                </div>
                <div class="chapter-action-box">
                    <a @click="show_setting = true" href="javascript:void(0)"
                        class="item-action show-chapter-theme-setting" title="Cài đặt giao diện">
                        <i class="fa-solid fa-gear"></i>
                    </a>
                    <a @click="scrollTarget" href="javascript:void(0)" class="item-action scroll-to-commnet-box"
                        title="Bình luận truyện">
                        <i class="fa-solid fa-comments"></i>
                    </a>
                    <a href="{{ route('client.story', ['story_slug' => $story['slug']]) }}" class="item-action"
                        title="Chi tiết truyện">
                        <i class="fa-solid fa-book"></i>
                    </a>
                    <a @click="resetStyles" href="javascript:void(0)" class="item-action" title="Trở về mặc định">
                        <i class="fa-solid fa-repeat"></i>
                    </a>
                    <a @click="showFormReport" href="javascript:void(0)" class="item-action"
                        modal-rs-target="modal-report" title="Báo lỗi chương">
                        <i class="fa-solid fa-circle-exclamation"></i>
                    </a>
                </div>
            </div>
        </div>
        {{-- Combo Mua chuowng Start --}}
        <div v-if="show_buy_chapter" class="jconfirm-light jconfirm-open" :class="{ 'jconfirm': show_buy_chapter }">
            <div class="jconfirm-bg"
                style="transition-duration: 0.4s; transition-timing-function: cubic-bezier(0.36, 0.55, 0.19, 1);"></div>
            <div class="jconfirm-scrollpane">
                <div class="jconfirm-row">
                    <div class="jconfirm-cell">
                        <div class="jconfirm-holder" style="padding-top: 40px; padding-bottom: 40px;">
                            <div class="jc-bs3-container container">
                                <div
                                    class="jc-bs3-row row justify-content-md-center justify-content-sm-center justify-content-xs-center justify-content-lg-center">
                                    <div class="jconfirm-box-container jconfirm-animated open-full-combo-box jconfirm-no-transition"
                                        style="transform: translate(0px, 0px); transition-duration: 0.4s; transition-timing-function: cubic-bezier(0.36, 0.55, 0.19, 1);">
                                        <div class="jconfirm-box jconfirm-hilight-shake jconfirm-type-default jconfirm-type-animated"
                                            role="dialog" aria-labelledby="jconfirm-box27957" tabindex="-1"
                                            style="transition-duration: 0.4s; transition-timing-function: cubic-bezier(0.36, 0.55, 0.19, 1); transition-property: all, margin;">
                                            <div @click="show_buy_chapter = false" class="jconfirm-closeIcon"
                                                style="display: block;">×</div>
                                            <div class="jconfirm-title-c"><span class="jconfirm-icon-c"></span><span
                                                    class="jconfirm-title">
                                                    <p class="title-open-full-combo">Mở Khóa Combo</p>
                                                </span></div>
                                            {{-- Step 1 --}}
                                            <div v-if="buy_combo_chapter.show == 'step_1'"
                                                class="jconfirm-content-pane no-scroll"
                                                style="transition-duration: 0.4s; transition-timing-function: cubic-bezier(0.36, 0.55, 0.19, 1); height: 298.422px; max-height: 741.141px;">
                                                <div class="jconfirm-content" id="jconfirm-box27957">
                                                    <div class="show-form-unlock-chapter-combo-result">
                                                        <form
                                                            class="relative text-[14px] md:text-[16px] pb-[5px] show-form-unlock-chapter-combo">

                                                            <div class="text-[#128c7e]">
                                                                <p class="mb-[2px]">- Số chương còn lại bạn chưa mở là
                                                                    <span
                                                                        class="font-bold italic">@{{ buy_combo_chapter.total_chapter }}</span>
                                                                    ,
                                                                    tương ứng là <span
                                                                        class="font-bold italic">@{{ buy_combo_chapter.total_coint }}LT</span>
                                                                    !
                                                                </p>

                                                            </div>
                                                            <p class="mb-1 mt-3 font-bold text-[#128c7e]">Từ chương (STT)
                                                            </p>
                                                            <select class="border border-[#ced4da] rounded py-2 w-[100%]"
                                                                v-model="buy_combo.start">
                                                                <option v-for="item in buy_combo_chapter.list_chapter"
                                                                    :value="item.position">@{{ item.name }}</option>
                                                            </select>

                                                            <p class="mb-1 mt-3 font-bold text-[#128c7e]">Đến chương (STT)
                                                            </p>
                                                            <select class="border border-[#ced4da] rounded py-2 w-[100%]"
                                                                v-model="buy_combo.end">
                                                                <option v-for="item in buy_combo_chapter.list_chapter"
                                                                    :value="item.position">@{{ item.name }}</option>
                                                            </select>
                                                            <p v-if="buy_combo.start > buy_combo.end"
                                                                class="text-[14px] text-[#ef1310]">Hãy lựa chọn chương theo
                                                                thứ tự tăng dần để mua combo!</p>

                                                            <p class="my-4 text-[#128c7e]">Hệ thống sẽ tự động lọc những
                                                                chương bạn đã mở!</p>
                                                            <div class="jconfirm-buttons !float-none !pb-0 inline-block">
                                                                <button @click="handleBuyCombo" type="button"
                                                                    class="btn btn-main-shadow !mb-0">Mở Combo</button>
                                                            </div>
                                                            <div class="jconfirm-buttons">
                                                                <button @click="show_buy_chapter = false" type="button"
                                                                    class="btn btn-default">Hủy</button>
                                                            </div>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
                                            {{-- Step 1  --}}
                                            {{-- Step 2 --}}
                                            <div v-if="buy_combo_chapter.show === 'step_2'"
                                                class="jconfirm-content-pane no-scroll"
                                                style="transition-duration: 0.4s; transition-timing-function: cubic-bezier(0.36, 0.55, 0.19, 1); height: 104.422px; max-height: 741.141px;">
                                                <div class="jconfirm-content" id="jconfirm-box68931">
                                                    <div class="show-form-unlock-chapter-combo-result">
                                                        <div class="show-form-unlock-chapter-combo-result">
                                                            <form
                                                                class="relative text-[14px] md:text-[16px] pb-[5px] formValidation"
                                                                accept-charset="utf8">

                                                                <div class="text-[#128c7e] mb-4">
                                                                    <p class="mb-[2px]">- Số chương sẽ mở: <span
                                                                            class="font-bold italic">@{{ buy_combo_chapter.show_chapter }}</span>
                                                                    </p>
                                                                    <p class="mb-[2px]">- Giá: <span
                                                                            class="font-bold italic">@{{ buy_combo_chapter.show_coint }}LT</span>
                                                                    </p>
                                                                </div>
                                                                <div
                                                                    class="jconfirm-buttons !float-none !pb-0 inline-block">
                                                                    <button @click="handleBuyComboServer" type="button"
                                                                        class="btn btn-main-shadow !mb-0">Thanh
                                                                        toán</button>
                                                                    <button @click="buy_combo_chapter.show = 'step_1'"
                                                                        type="button"
                                                                        class="btn btn-gray-shadow !mb-0 btn-unlock-all-chapter">Quay
                                                                        lại</button>
                                                                </div>
                                                                <div class="jconfirm-buttons">
                                                                    <button @click="show_buy_chapter = false"
                                                                        type="button"
                                                                        class="btn btn-default">Hủy</button>
                                                                </div>
                                                            </form>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            {{-- Step 2 --}}
                                            <div class="jconfirm-clear"></div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        {{-- Combo Mua chuowng End --}}

        {{-- Thanh điều khiển Nghe chương --}}
        <div v-if="tts.open" v-cloak class="tts-player">
            <div class="tts-row">
                <div>
                    <div class="tts-title"><i class="fa-solid fa-headphones"></i> Nghe chương</div>
                    <div class="tts-status" :class="{ 'tts-error': tts.error }">@{{ ttsStatusText }}</div>
                    <div v-if="tts.notice && !tts.error" class="tts-status">@{{ tts.notice }}</div>
                </div>
                <button type="button" class="tts-icon tts-close" title="Đóng" @click="ttsClose">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
            <div v-if="tts.state === 'loading'" class="tts-progress">
                <div :style="{ width: Math.round(tts.progress * 100) + '%' }"></div>
            </div>
            <div v-else class="tts-controls">
                <button type="button" class="tts-icon" title="Đoạn trước" @click="ttsSeek(-1)" :disabled="!ttsActive">
                    <i class="fa-solid fa-backward-step"></i>
                </button>
                <button type="button" class="tts-icon tts-main" :title="ttsPlaying ? 'Tạm dừng' : 'Nghe'" @click="ttsToggle">
                    <i :class="ttsPlaying ? 'fa-solid fa-pause' : 'fa-solid fa-play'"></i>
                </button>
                <button type="button" class="tts-icon" title="Đoạn sau" @click="ttsSeek(1)" :disabled="!ttsActive">
                    <i class="fa-solid fa-forward-step"></i>
                </button>
                <button type="button" class="tts-icon" title="Dừng" @click="ttsStop" :disabled="!ttsActive">
                    <i class="fa-solid fa-stop"></i>
                </button>
                <select v-model="tts.voiceKey" @change="ttsSetVoice" class="tts-select tts-voice" title="Giọng đọc">
                    <optgroup v-if="tts.modelOk" :label="'Giọng AI (lần đầu tải ~' + tts.downloadMb + ' MB)'">
                        <option v-for="v in tts.modelVoices" :value="'m:' + v.id">@{{ v.name }}</option>
                    </optgroup>
                    <optgroup v-if="tts.speechOk" label="Giọng có sẵn của máy">
                        <option v-for="v in tts.deviceVoices" :value="'s:' + v.id">@{{ v.name }}</option>
                        <option v-if="!tts.deviceVoices.length" value="s:">Giọng mặc định</option>
                    </optgroup>
                </select>
                <select v-model.number="tts.speed" @change="ttsSetSpeed" class="tts-select" title="Tốc độ đọc">
                    <option v-for="s in [0.8, 0.9, 1, 1.1, 1.2, 1.35, 1.5]" :value="s">@{{ s }}x</option>
                </select>
                <label class="tts-check"><input type="checkbox" v-model="tts.autoNext" @change="ttsSaveAutoNext"> Tự sang chương sau</label>
            </div>
        </div>

    </div>

    {{-- Comment Start --}}
    {{-- <div class="container mt-6">
                <div id="comment-chapter-box"
                    class="box-comment-wapper p-3 rounded bg-[#fff] mb-6 shadow-[2px_2px_6px_rgba(0,0,0,.13)]">
                    <div class="fb-comments" data-href="{{ route('client.story', ['story_slug' => $story['slug']]) }}"
                        data-width="100%" data-colorscheme="dark" data-numposts="10" data-mobile="true"></div>
                </div>
            </div> --}}
    <div id="comment_block" class="container">
        @include('client_page.part_stories.story_comment')

    </div>

    {{-- Comment End --}}

    @if (!$is_admin)
        {{-- @include('parts.ads.ads_modal_redirect') --}}
    @endif
    {{-- Quảng cáo adsense Start --}}
    @if (((bool) env('IS_ADSENSE', false)) && $chaper['money'] == 0)
        @include('parts.ads.adsense_social')
    @endif
    {{-- Quảng cáo adsense End --}}

    {{-- <a id="scroll-to-top-btn" class="bottom-right"><i class="fas fa-angle-double-up"></i></a> --}}
    @php($ttsConfig = \App\Http\Helpers\TtsHelper::clientConfig())
    @if ($ttsConfig)
        <script src="{{ asset('assets_global/js/tts/chapter-tts.js?v=' . FVN_VERSION_LARAVEL) }}"></script>
    @endif
    <script>
        // Nghe chương: bộ phát và danh sách đoạn để ngoài Vue (Vue 2 sẽ biến AudioContext, Range... thành reactive nếu để trong data)
        var TTS_CONFIG = {{ Illuminate\Support\Js::from($ttsConfig) }};
        var TTS_MODEL_OK = !!(TTS_CONFIG && TTS_CONFIG.assets && window.ChapterTTS && ChapterTTS.isSupported());
        var TTS_SPEECH_OK = !!(TTS_CONFIG && window.WebSpeechTTS && WebSpeechTTS.isSupported());
        var ttsEngines = {}; // model: giọng AI chạy trên máy, speech: giọng có sẵn của hệ điều hành
        var chapterTts = null; // bộ đang dùng
        var ttsParagraphs = [];
        var vue_chapter_app = {
            loading: false,
            show_setting: false,
            show_error_report: false,
            show_buy_chapter: false,
            user: {{ Illuminate\Support\Js::from($user) }},
            show: {
                chapter_top: false,
                chapter_bottom: false,
                setting: false
            },
            styles: {
                fontSize: LocalStorageHelper.get('chaper_font_size', 20),
                lineHeight: LocalStorageHelper.get('chaper_line_height', 24),
                fontFamily: LocalStorageHelper.get('chaper_font_family', 'Roboto'),
                backgroundColor: LocalStorageHelper.get('chaper_background_color', '#ffffff'),
                color: LocalStorageHelper.get('chaper_color', '#292e33'),
            },
            items: [],
            querySearch: {
                total: 0,
                page: 1,
                per_page: 50,
                order_by: 'id',
                order_type: 'ASC'
            },
            itemDetail: {
                story_id: {{ $story['id'] }},
                chapter_id: {{ $chaper['id'] }},
                content: ''
            },
            buy_combo_chapter: {
                total_chapter: 0,
                total_coint: 0,
                list_chapter: [],
                show: 'step_1',
                show_chapter: 0,
                show_coint: 0
            },
            buy_combo: {
                start: 0,
                end: 0,
            },
            story: {{ Illuminate\Support\Js::from($story) }},
            chaper: {{ Illuminate\Support\Js::from($chaper) }},
            apiUrl: FVN_LARAVEL_HOME + '/read',
            apiMember: FVN_LARAVEL_HOME + '/api/member',
            pointInTime: null,
            link_next: {{ Illuminate\Support\Js::from($link_next) }},
            tts: {
                open: false,
                state: 'idle', // idle | loading | buffering | playing | paused
                status: '',
                progress: 0,
                paragraph: -1,
                total: 0,
                error: '',
                notice: '',
                ended: false,
                needTap: false,
                modelOk: TTS_MODEL_OK,
                speechOk: TTS_SPEECH_OK,
                downloadMb: TTS_CONFIG ? TTS_CONFIG.downloadMb : 0,
                modelVoices: window.ChapterTTS ? ChapterTTS.VOICES : [],
                deviceVoices: [],
                voiceKey: '', // 'm:<id>' giọng AI, 's:<voiceURI>' giọng của máy
                speed: Number(LocalStorageHelper.get('tts_speed', 1)),
                autoNext: LocalStorageHelper.get('tts_auto_next', '1') === '1',
            },
        };
        var appChapter = new Vue({
            el: '#app_chapter',
            data: vue_chapter_app,
            mounted: function() {
                this.addViewStory();
                this.addHistoryReadStory();
                this.ttsAutoStart();
            },
            computed: {
                isAffiliate() {
                    if (!(this.chaper.position % 5 == 0) || (this.chaper.money > 0)) {
                        return true;
                    } else {
                        return false;
                    }
                },
                ttsActive() {
                    return ['playing', 'buffering', 'paused'].includes(this.tts.state);
                },
                ttsPlaying() {
                    return this.tts.state === 'playing' || this.tts.state === 'buffering';
                },
                ttsLocked() {
                    // Chương trả phí chưa mua: nội dung chỉ là phần xem trước
                    return this.chaper.money > 0 && !this.chaper.unlocked_content;
                },
                ttsStatusText() {
                    const t = this.tts;
                    const pos = `đoạn ${t.paragraph + 1}/${t.total}`;
                    if (t.error) return t.error;
                    if (t.needTap) return 'Bấm ▶ để nghe tiếp chương này';
                    if (t.state === 'loading') return t.status || 'Đang chuẩn bị giọng đọc...';
                    if (t.state === 'buffering') return t.paragraph >= 0 ? `Đang tạo giọng đọc (${pos})...` : 'Đang tạo giọng đọc...';
                    if (t.state === 'playing') return `Đang đọc ${pos}`;
                    if (t.state === 'paused') return `Tạm dừng ở ${pos}`;
                    if (t.ended) return this.ttsLocked ? 'Hết phần xem trước. Mua chương để nghe tiếp.' : 'Đã đọc hết chương';
                    if (t.paragraph >= 0) return `Đã dừng ở ${pos}. Bấm ▶ để nghe tiếp.`;
                    if (t.voiceKey.startsWith('s:')) return 'Bấm ▶ để nghe bằng giọng đọc của máy.';
                    return `Bấm ▶ để nghe. Lần đầu sẽ tải giọng AI (khoảng ${t.downloadMb} MB), các lần sau mở ngay.`;
                }
            },
            methods: {
                // ================= Nghe chương (TTS chạy trên máy người đọc) =================
                ttsDefaultKey() {
                    let key = String(LocalStorageHelper.get('tts_voice', ''));
                    if (/^\d+$/.test(key)) key = 'm:' + key; // giá trị lưu từ bản thử nghiệm
                    const modelFailed = sessionStorage.getItem('tts_model_failed') === '1';
                    if (key.startsWith('m:') && this.tts.modelOk && !(modelFailed && this.tts.speechOk)) return key;
                    if (key.startsWith('s:') && this.tts.speechOk) return key;
                    return this.tts.modelOk && !(modelFailed && this.tts.speechOk) ? 'm:1' : 's:';
                },
                // Trả về bộ đọc ứng với giọng đang chọn (tạo nếu chưa có)
                ttsEngine() {
                    if (!this.tts.voiceKey) this.tts.voiceKey = this.ttsDefaultKey();
                    const key = this.tts.voiceKey;
                    const mode = key.startsWith('m:') ? 'model' : 'speech';
                    let engine = ttsEngines[mode];
                    if (!engine) {
                        engine = mode === 'model' ?
                            new ChapterTTS({ workerUrl: TTS_CONFIG.workerUrl, assets: TTS_CONFIG.assets }) :
                            new WebSpeechTTS();
                        engine.on = this.ttsHandlers(engine);
                        ttsEngines[mode] = engine;
                    }
                    engine.voiceId = mode === 'model' ? Number(key.slice(2)) : (key.slice(2) || null);
                    engine.speed = this.tts.speed;
                    chapterTts = engine;
                    return engine;
                },
                ttsHandlers(engine) {
                    // Bỏ qua sự kiện của bộ đọc không còn được dùng (vd. model tải xong sau khi đã đổi sang giọng của máy)
                    const mine = (fn) => (...args) => {
                        if (chapterTts === engine) fn(...args);
                    };
                    return {
                        status: mine((text, progress) => {
                            this.tts.status = text;
                            if (progress !== null) this.tts.progress = progress;
                        }),
                        state: mine((s) => {
                            this.tts.state = s;
                        }),
                        paragraph: mine((i) => {
                            this.tts.paragraph = i;
                            this.tts.needTap = false;
                            if (ttsParagraphs[i]) ChapterTTS.scrollToRange(ttsParagraphs[i].range);
                        }),
                        end: mine(() => this.ttsOnEnd()),
                        error: mine((message) => {
                            this.tts.error = 'Lỗi giọng đọc: ' + message;
                        }),
                        blocked: mine(() => {
                            this.tts.needTap = true;
                        }),
                    };
                },
                ttsLoadDeviceVoices() {
                    if (!this.tts.speechOk) return Promise.resolve([]);
                    if (!this._ttsVoices) {
                        this._ttsVoices = WebSpeechTTS.vietnameseVoices().then((list) => {
                            this.tts.deviceVoices = list.map((v) => ({ id: v.voiceURI, name: WebSpeechTTS.voiceLabel(v) }));
                            return this.tts.deviceVoices;
                        });
                    }
                    return this._ttsVoices;
                },
                ttsOpen() {
                    if (!this.tts.modelOk && !this.tts.speechOk) {
                        jAlertCLient('Trình duyệt này chưa hỗ trợ nghe chương. Hãy dùng Chrome, Edge, Firefox hoặc Safari bản mới.', 'danger');
                        return;
                    }
                    this.tts.open = true;
                    this.ttsLoadDeviceVoices();
                    this.ttsPlay(0);
                },
                async ttsPlay(start) {
                    const engine = this.ttsEngine();
                    engine.unlockAudio(); // phải gọi trước mọi await, ngay trong sự kiện bấm
                    this.tts.error = '';
                    this.tts.ended = false;
                    this.tts.needTap = false;
                    await this.$nextTick();
                    ttsParagraphs = this.$refs.chapterContent ? ChapterTTS.collectParagraphs(this.$refs.chapterContent) : [];
                    this.tts.total = ttsParagraphs.length;
                    if (!ttsParagraphs.length) {
                        this.tts.error = 'Chương này không có nội dung để đọc';
                        return;
                    }
                    try {
                        await engine.play(ttsParagraphs, start);
                        // Giọng của máy: hiện đúng giọng đã được chọn tự động
                        if (engine.mode === 'speech' && chapterTts === engine && engine.voiceId) this.tts.voiceKey = 's:' + engine.voiceId;
                    } catch (e) {
                        if (chapterTts !== engine) return; // đã đổi sang giọng khác trong lúc tải
                        if (engine.mode === 'model' && (await this.ttsLoadDeviceVoices()).length) {
                            // Không tải / chạy được model: dùng giọng của máy, lần sau trong phiên này không thử lại
                            sessionStorage.setItem('tts_model_failed', '1');
                            this.tts.notice = 'Không tải được giọng AI (' + e.message + '), đang dùng giọng của máy.';
                            this.tts.voiceKey = 's:';
                            return this.ttsPlay(start);
                        }
                        this.tts.error = (engine.mode === 'model' ? 'Không tải được giọng đọc: ' : '') + e.message;
                    }
                },
                ttsToggle() {
                    const engine = this.ttsEngine();
                    if (this.tts.needTap) {
                        engine.unlockAudio();
                        if (engine.state === 'paused') engine.resume();
                        this.tts.needTap = false;
                    } else if (this.ttsPlaying) {
                        engine.pause();
                    } else if (this.tts.state === 'paused') {
                        engine.unlockAudio();
                        engine.resume();
                    } else if (this.tts.state === 'idle') {
                        const from = !this.tts.ended && this.tts.paragraph >= 0 ? this.tts.paragraph : 0;
                        this.ttsPlay(from);
                    }
                },
                ttsSeek(delta) {
                    if (!chapterTts || !this.ttsActive) return;
                    chapterTts.seek(Math.max(0, this.tts.paragraph) + delta);
                },
                ttsStop() {
                    if (chapterTts) chapterTts.stop();
                },
                ttsClose() {
                    this.ttsStop();
                    this.tts.open = false;
                    this.tts.needTap = false;
                },
                ttsSetVoice() {
                    const key = this.tts.voiceKey;
                    LocalStorageHelper.set('tts_voice', key);
                    if (key.startsWith('m:')) sessionStorage.removeItem('tts_model_failed');
                    this.tts.notice = '';
                    const old = chapterTts;
                    const wasOn = this.ttsActive || this.tts.state === 'loading';
                    const from = Math.max(0, this.tts.paragraph);
                    const engine = this.ttsEngine();
                    if (old && old !== engine) {
                        // Đổi giữa giọng AI và giọng của máy: dừng bộ cũ, đọc tiếp bằng bộ mới
                        old.stop();
                        this.tts.state = 'idle';
                        if (wasOn) this.ttsPlay(from);
                    } else {
                        engine.setVoice(engine.voiceId);
                    }
                },
                ttsSetSpeed() {
                    LocalStorageHelper.set('tts_speed', this.tts.speed);
                    this.ttsEngine().setSpeed(this.tts.speed);
                },
                ttsSaveAutoNext() {
                    LocalStorageHelper.set('tts_auto_next', this.tts.autoNext ? '1' : '0');
                },
                ttsOnEnd() {
                    this.tts.ended = true;
                    this.tts.paragraph = -1;
                    if (this.tts.autoNext && !this.ttsLocked && this.link_next && this.link_next !== '#') {
                        sessionStorage.setItem('tts_autoplay', '1');
                        location.href = this.link_next;
                    }
                },
                ttsAutoStart() {
                    // Vừa nghe hết chương trước và bật "Tự sang chương sau"
                    if (sessionStorage.getItem('tts_autoplay') !== '1') return;
                    sessionStorage.removeItem('tts_autoplay');
                    if (!this.isAffiliate || !(this.tts.modelOk || this.tts.speechOk)) return;
                    this.tts.open = true;
                    this.ttsLoadDeviceVoices();
                    this.ttsPlay(0).then(() => {
                        // Trình duyệt có thể chặn phát âm thanh khi chưa có thao tác trên trang mới: nhờ người đọc bấm ▶
                        // (giọng của máy báo qua sự kiện blocked)
                        setTimeout(() => {
                            const engine = chapterTts;
                            if (engine && engine.mode === 'model' && engine.ctx && engine.ctx.state === 'suspended' &&
                                this.tts.state !== 'paused') this.tts.needTap = true;
                        }, 1000);
                    });
                },
                // ================= Hết phần Nghe chương =================

                isAuthLogin() {
                    if (!this.user) {
                        jAlertCLient("Đăng nhập tài khoản", 'danger');
                        return true;
                    }
                },
                showFormReport() {
                    if (this.isAuthLogin()) {
                        return;
                    }
                    this.show_error_report = true
                },
                addContentToCanvas() {
                    // const element = this.$refs.htmlContentHolder;


                },
                addViewStory() {
                    setTimeout(async () => {
                        let jsonData = await new RouteApi().post(`${this.apiUrl}/increase-views`, {
                            story_id: this.story.id,
                            chaper_id: this.chaper.id
                        });
                        if (jsonData.status) {
                            jAlertCLient(jsonData.message, 'success');
                        } else {
                            jAlertCLient(jsonData.message, 'danger');
                        }
                    }, 60000);
                },
                showToggle(name) {
                    this.show[name] = !this.show[name];
                },
                resetStyles() {
                    this.styles = {
                        fontSize: 20,
                        lineHeight: 24,
                        fontFamily: 'Roboto',
                        backgroundColor: '#ffffff',
                        color: '#292e33'
                    };
                },
                setStyles(color, background) {
                    this.styles.color = color;
                    this.styles.backgroundColor = background;
                },
                addHistoryReadStory() {
                    let listStoryHistory = LocalStorageHelper.getObject('fvn_story_history', []);
                    let story = {
                        id: this.story.id,
                        title: this.story.title,
                        slug: this.story.slug,
                        link: this.story.link,
                        is_convert: this.story.is_convert,
                        chapter_name: this.chaper.name,
                        slug_chapter: this.chaper.slug,
                        position: this.chaper.position,
                        link_chapter: this.chaper.link,

                    }
                    let results = [];
                    results.push(story);
                    if (listStoryHistory.length > 0) {
                        for (let i = 0; i < listStoryHistory.length; i++) {
                            if (listStoryHistory[i].id != story.id) {
                                results.push(listStoryHistory[i]);
                            }
                            if (results.length >= 8) {
                                break;
                            }
                        }
                    }
                    LocalStorageHelper.setObject('fvn_story_history', results);

                },
                scrollTarget() {
                    const target = document.getElementById('comment_block');
                    target.scrollIntoView({
                        behavior: 'smooth', // Cuộn mượt mà (không nhảy bộp phát)
                        block: 'start' // Căn lề trên của mục tiêu sát mép trình duyệt
                    });
                },
                affLinkClick() {
                    this.chaper.position += 1;

                },

                async sendReportChapter() {
                    let jsonData = await new RouteApi().post(`${this.apiMember}/report-chapter`, this
                        .itemDetail);
                    this.show_error_report = false;
                    if (jsonData.status) {
                        jAlertCLient(jsonData.message, 'success');
                    } else {
                        jAlertCLient(jsonData.message, 'danger');
                    }
                },
                async buyChapter() {
                    this.loading = true;
                    let jsonData = await new RouteApi().post(`${this.apiMember}/order-chapter`, {
                        story_id: this.story.id,
                        chaper_position: this.chaper.position
                    });
                    this.loading = false;

                    if (jsonData.status) {
                        jAlertCLient(jsonData.message, 'success');
                        setTimeout(() => {
                            location.reload();
                        }, 3000);
                    } else {
                        jAlertCLient(jsonData.message, 'danger');
                    }
                },
                async getBuyComboChapter() {
                    this.loading = true;
                    let jsonData = await new RouteApi().get(
                        `${this.apiMember}/total-buy-chapter/${this.story.id}`);
                    if (jsonData.status) {
                        this.buy_combo_chapter.total_chapter = jsonData.total_chapter;
                        this.buy_combo_chapter.total_coint = jsonData.total_coint;
                        this.buy_combo_chapter.show = 'step_1';
                        this.buy_combo_chapter.list_chapter = jsonData.data;
                        this.buy_combo.start = jsonData.data[0].position;
                        this.buy_combo.end = jsonData.data[jsonData.data.length - 1].position;
                    } else {
                        jAlertCLient(jsonData.message, 'danger');
                    }
                    this.loading = false;
                },
                async showFormBuyCombo() {
                    await this.getBuyComboChapter();
                    this.show_buy_chapter = true;
                },
                handleBuyCombo() {
                    if (this.buy_combo.start > this.buy_combo.end) {
                        jAlertCLient("Hãy lựa chọn chương theo thứ tự tăng dần để mua combo!", 'danger');
                        return;
                    }
                    // Xử lý logic mua combo ở đây
                    this.buy_combo_chapter.show_chapter = 0;
                    this.buy_combo_chapter.show_coint = 0;
                    for (let i = 0; i < this.buy_combo_chapter.list_chapter.length; i++) {
                        const chapter = this.buy_combo_chapter.list_chapter[i];
                        if (chapter.position >= this.buy_combo.start && chapter.position <= this.buy_combo.end) {
                            this.buy_combo_chapter.show_chapter += 1;
                            this.buy_combo_chapter.show_coint += chapter.money;
                        }
                    }
                    this.buy_combo_chapter.show = 'step_2';
                },
                async handleBuyComboServer() {
                    this.loading = true;
                    let jsonData = await new RouteApi().post(`${this.apiMember}/buy-combo-chapter`, {
                        story_id: this.story.id,
                        start_position: this.buy_combo.start,
                        end_position: this.buy_combo.end
                    });
                    this.loading = false;
                    if (jsonData.status) {
                        jAlertCLient(jsonData.message, 'success');
                        setTimeout(() => {
                            location.reload();
                        }, 3000);
                    } else {
                        jAlertCLient(jsonData.message, 'danger');
                    }
                }
            },
            watch: {
                'styles.fontSize'(newVal) {
                    this.addContentToCanvas();
                    LocalStorageHelper.set('chaper_font_size', newVal);
                },
                'styles.lineHeight'(newVal) {
                    this.addContentToCanvas();
                    LocalStorageHelper.set('chaper_line_height', newVal);
                },
                'styles.fontFamily'(newVal) {
                    this.addContentToCanvas();
                    LocalStorageHelper.set('chaper_font_family', newVal);
                },
                'styles.backgroundColor'(newVal) {
                    LocalStorageHelper.set('chaper_background_color', newVal);
                },
                'styles.color'(newVal) {
                    this.addContentToCanvas();
                    LocalStorageHelper.set('chaper_color', newVal);
                },
                'show_error_report'(newVal) {
                    const element = this.$refs.formReportChapter;
                    if (newVal) {
                        element.classList.remove('invisible', 'pointer-events-none', 'opacity-0');
                    } else {
                        element.classList.add('invisible', 'pointer-events-none', 'opacity-0');
                    }
                }
            },
        });
    </script>
@endsection

@section('scripts')
    @if (!$is_admin)
        <script src="{{ asset('assets_global/js/website_security.js?v=' . FVN_VERSION_LARAVEL) }}"></script>
    @endif
@endsection
