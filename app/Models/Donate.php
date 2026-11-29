<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\Filterable;

class Donate extends Model
{
    use HasFactory, Filterable;
    private $joinUser = false;
    private $joinStory = false;
    private $joinStoryAndUser = false;

    public $filterKeywords = []; // Sử dụng trong trường hợp có trường keyword
    public $filterFields  = ['user_id', 'story_id']; // SỬ dụng khi tìm kiếm (==) dữ liệu cùng với tên trường trong DB
    public $filterTextFields = []; //Ử dụng khi tìm kiếm (LIKE) dữ liệu cùng với tên trường trong DB, ưu tiên trước filterFields

    protected $fillable = [
        'user_id',
        'story_id',
        'money',
        'content'
    ];
    public $timestamps = true;

    public function scopeGetByStory($query, $story_id)
    {
        if (is_array($story_id)) {
            $query->whereIn('donates.story_id', $story_id);
        } else {
            $query->where('donates.story_id', $story_id);
        }
        return $query;
    }
    public function scopeGetByUser($query, $user_id)
    {
        $query->where('donates.user_id', $user_id);
        return $query;
    }

    public function scopeJoinUser($query)
    {
        if ($this->joinUser) {
            return $query;
        }
        $query->select('donates.*', 'u.name', 'u.avatar', 'u.name')
            ->leftJoin('users as u', function ($join) {
                $join->on('donates.user_id', '=', 'u.id');
            });

        $this->joinUser = true;

        return $query;
    }

    public function scopeJoinStory($query)
    {
        if ($this->joinStory) {
            return $query;
        }
        $query->select('donates.*', 's.title', 's.slug')
            ->leftJoin('stories as s', function ($join) {
                $join->on('donates.story_id', '=', 's.id');
            });

        $this->joinStory = true;
        return $query;
    }

    public function scopeJoinStoryAndUser($query)
    {
        if ($this->joinStory) {
            return $query;
        }
        $query->select('donates.*', 's.title', 's.slug', 'u.name')
            ->leftJoin('stories as s', function ($join) {
                $join->on('donates.story_id', '=', 's.id');
            })
            ->leftJoin('users as u', function ($join) {
                $join->on('donates.user_id', '=', 'u.id');
            });

        $this->joinStoryAndUser = true;
        return $query;
    }
}
