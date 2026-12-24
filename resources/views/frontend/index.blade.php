<!DOCTYPE html>
<html lang="zxx" class="no-js">

<head>
  <meta charset="utf-8" />
  <title> CWC CCTV LIVE VIEW </title>

  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <meta name="theme-color" content="#e8f1ff">
  <!--Website-favicon-->
  <link rel="shortcut icon" href="{{ asset('backend/assets/images/favicon.ico') }}">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css" rel="stylesheet">

  <!--Plugin-css-->
  <link href="{{ asset('frontend/css/bootstrap.min.css') }}" rel="stylesheet">
  <link
    href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800;900&amp;family=Roboto:wght@400;500;700&amp;display=swap"
    rel="stylesheet">
  <!-- owl carousel -->
  <link rel="stylesheet" href="{{ asset('frontend/owlcarousel/assets/owl.carousel.min.css') }}">
  <link rel="stylesheet" href="{{ asset('frontend/owlcarousel/assets/owl.theme.default.min.css')}}">

  <!-- Template-style-->
  <link href="{{ asset('frontend/css/style.css') }}" rel="stylesheet">
  <link href="{{ asset('frontend/css/responsive.css') }}" rel="stylesheet">
  <style>
    html {
      scroll-behavior: smooth;
    }

    .col-md-3 {
      padding: 10px;
    }

    .item {
      align-items: center;
      background-color: tomato;
      color: white;
      display: flex;
      justify-content: center;
    }
  </style>
</head>

<body>
  <p>
    <!--Start Preloader -->
    <!--End Preloader -->
  </p>
  <header style="background: rgb(245, 245, 245);">
    <div class="p-4">
      <center> <img src="{{ asset('frontend/images/logo-cwc.png')}}" class="img-fluid"></center>
    </div>
  </header> <!-- Header End -->
  <div class="sec-heading text-center pera-block header">
    <div class="row justify-content-center">
      <div class="col-lg-10">
        <div class="about-content-home m-mb60 pera-block text-center">
          <h3 class=" mb-0 p-4"> IP CCTV LIVE <span class="ree-tt"> STREAMING</span>
            <a href="{{ route('admin.logout') }}" class="btn back-home bg-white">
              <span><i class="fa fa-sign-out" aria-hidden="true"></i></span> Logout
            </a>
          </h3>
        </div>
      </div>
    </div>
  </div>

  <section id="home" class="home-hero">
    <div class="owl-carousel owl-theme">
      <div class="item"> <img src="{{ asset('frontend/images/banner1.png')}}" alt=""></div>
      <div class="item"> <img src="{{ asset('frontend/images/banner2.png')}}" alt=""></div>
      <div class="item"> <img src="{{ asset('frontend/images/banner3.png')}}" alt=""></div>
    </div>
  </section>
  <!--hero Section End-->
  <!--start home-about  -->
  <section id="about" class="home-about sec-pad r-bg-a">
    <div class="container">
      <div class="row justify-content-center">
        <div class="col-lg-10">
          <div class="about-content-home m-mb60 pera-block text-center">
            <h2> Regional Offices<span class="ree-tt-links"> Links</span> </h2>
          </div>
        </div>
      </div>
      <div class="row justify-content-center">
        <div class="col-lg-12 mt60">
          <div class="row">
            @foreach($regions as $region)
            <div class="col-md-3"><a href="{{ route('cwc.warehouse', ['slug' =>  $region->ro_slug]) }}">{{ strtoupper($region->ro_name) }}</a>
            </div>
            @endforeach

          </div>
        </div>
      </div>
    </div>
  </section>
  <!--Start footer-->
  <footer
    style="background-image: initial; background-position: initial; background-size: initial; background-repeat: initial; background-attachment: initial; background-origin: initial; background-clip: initial;">
    <div class="p-4">
      <center><span style="background-color: rgb(255, 255, 255);"><a href="#"><img width="86" height="50" alt=""
              style="width: 56px; height: auto;" src="{{ asset('frontend/images/railtel-logo.png')}}" /></a></span></center>
      <p style="font-size: 12px; text-align:center; font-weight: 700;">Developed And Maintained By <a style="color: rgb(34, 18, 255);"
          href="https://www.railtel.in/">Railtel.</a></p>
      <!-- <center><span style="font-size: 9pt;"><b>Developed And Maintained By</b> <a style="color: rgb(34, 18, 255);font-size: 9pt;"
            href="https://www.railtel.in/"><b>Railtel</b></a></span>
      </center> -->
    </div>
  </footer>
  <!-- End footer section -->
  <!-- owl carousel -->
  <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js"
    integrity="sha512-v2CJ7UaYy4JwqLDIrZUI/4hqeoQieOmAZNXBeQyjo21dadnwR+8ZaIJVT8EE2iyI61OV8e6M8PP2/4hpQINQ/g=="
    crossorigin="anonymous" referrerpolicy="no-referrer"></script>
  <script src="{{ asset('frontend/owlcarousel/owl.carousel.min.js')}}"></script>
  <script>
    // owl carousel Jquery script
    $(document).ready(function($) {
      $(".owl-carousel").owlCarousel({
        loop: true,
        margin: 10,
        dots: false,
        nav: true,
        autoplay: true,
        items: 1
      });
    });
  </script>
</body>

</html>