{{--
| Shown when the files sent together are bigger than PHP allows (post_max_size).
| This page appears before the session starts, so it uses Laravel's plain error layout.
--}}
@extends('errors::minimal')

@section('title', 'Files too large')
@section('code', '413')
@section('message', 'The files were too large to send together. Go back and attach up to 5 files of 20 MB or smaller.')
