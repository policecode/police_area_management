<div id="story-donate-box">
    <div class="story-donate-box py-3 px-2 rounded bg-[#fff] mb-6 shadow-[2px_2px_6px_rgba(0,0,0,.13)]">
        <p class="text-[1.125rem] md:text-[1.25rem] mb-4 font-bold text[rgba(0,0,0,0.8)] pb-2 border-b border-[#ccc]">Bạn
            đọc ủng hộ Contributor (@{{ querySearch.total }})</p>
        <div v-for="item in items" class="flex gap-3 lg:gap-4 mb-5">
            <div class="w-[46px] ">
                <a :href="item.url_profile" class="c-img pt-[100%] rounded-[50%] overflow-hidden" title="Zoro">
                    <picture>
                        <img loading="lazy" :src="item.url_avatar" :data-src="item.url_avatar" :alt="item.name"
                            class="img-fluid">
                    </picture>
                </a>
            </div>
            <div class="flex-1">
                <div class="flex justify-between gap-2 text-[1rem] font-bold">
                    <p>
                        <a :href="item.url_profile" class="text-[#128c7e]"
                            :title="item.name">@{{ item.name }}</a>
                    </p>
                    <p>@{{ item.money }} LT</p>
                </div>
                <p class="text-[12px]">@{{ getStringAfterTime(item.after_minutes) }}</p>
                <div class="inline-block bg-[#ccdbdc] rounded-[5px] px-3 py-2 mt-2 text-[0.875rem] md:text-[0.9375rem]">
                    @{{ item.content }}
                </div>
            </div>
        </div>
        <fvn-paging-client :page="querySearch.page" :per_page="querySearch.per_page" :total="querySearch.total"
            @change-page="(page) => nextPage(page)" :show_page="5" :name_id="'story-donate-box'"></fvn-paging-client>

    </div>
</div>
<script>
    var vue_story_list_donate_app = {
        loading: false,
        showDesc: false,
        show_box: 'introduce',
        user: {{ Illuminate\Support\Js::from($user) }},
        avatar_default: '{{ asset('assets/images/avatar_default.png') }}',
        items: [],
        querySearch: {
            total: 0,
            page: 1,
            per_page: 5,
            story_id: {{ $story['id'] }},
            order_by: 'id',
            order_type: 'DESC'
        },
        itemDetail: {{ Illuminate\Support\Js::from($story) }},
        apiUrl: FVN_LARAVEL_HOME + '/story',
        pointInTime: null,
    };
    var appListDonateStory = new Vue({
        el: '#story-donate-box',
        data: vue_story_list_donate_app,
        mounted: function() {
            this.searchItem();
        },
        computed: {

        },
        methods: {
            searchItem() {
                this.getItems();
                this.getPaging();
            },

            async getItems() {
                this.loading = true;
                // this.items = [];
                this.buildQueryItem();
                const jsonData = await new RouteApi().get(this.getItemUrl);

                this.loading = false;
                if (jsonData.result) {
                    this.items = jsonData.data;
                } else {
                    this.items = [];
                    // jAlert(jsonData.message);
                }
            },
            async getPaging() {
                this.buildQueryItem(true);
                let jsonData = await new RouteApi().get(this.getItemUrl);
                this.querySearch.total = jsonData.total;
            },
            buildQueryItem(task, changeUrl) {
                if (changeUrl == undefined) {
                    changeUrl = true;
                }
                if (task == 'export') {
                    this.getItemUrl = this.apiUrl + '.export';
                } else if (task) {
                    this.getItemUrl = this.apiUrl + '/get-list-donates?is_paginate=1';
                } else {
                    this.getItemUrl = this.apiUrl + '/get-list-donates?is_paginate=';
                }
                let paramSearch = {};
                for (const i in this.querySearch) {
                    let value = this.querySearch[i];
                    if (i == 'book_date_min' || i == 'book_date_max') {
                        value = format_date(value);
                    }
                    paramSearch[i] = value
                    this.getItemUrl += '&' + i + '=' + value;
                }
            },
            nextPage(page) {

                this.querySearch.page = page;
                this.getItems();
            },

            getStringAfterTime(after_minutes) {
                if (after_minutes < 60) {
                    return after_minutes + ' phút trước';
                } else if (after_minutes < 60 * 24) {
                    return Math.floor(after_minutes / 60) + ' giờ trước';
                } else if (after_minutes < 60 * 24 * 30) {
                    return Math.floor(after_minutes / (60 * 24)) + ' ngày trước';
                } else if (after_minutes < 60 * 24 * 30 * 365) {
                    return Math.floor(after_minutes / (60 * 24 * 30)) + ' tháng trước';
                } else {
                    return Math.floor(after_minutes / (60 * 24 * 30 * 365)) + ' năm trước';
                }
            },

        },
        watch: {
            showDesc(newVal) {
                if (newVal) {
                    this.querySearch.order_type = 'DESC';
                } else {
                    this.querySearch.order_type = 'ASC';
                }
                this.searchItem();
            }
        },
    });
</script>
