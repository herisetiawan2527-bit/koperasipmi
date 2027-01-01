@props(['isi'])
<section class="kotak">{!! view('jendela', [...$isi, 'sebaris' => true])->render() !!}</section>
