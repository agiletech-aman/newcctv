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
  <link href="{{ asset('frontend/css/bootstrap.min.css')}}" rel="stylesheet">
  <link
    href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800;900&amp;family=Roboto:wght@400;500;700&amp;display=swap"
    rel="stylesheet">
  <!-- Template-style-->
  <link href="{{ asset('frontend/css/style.css')}}" rel="stylesheet">
  <link href="{{ asset('frontend/css/responsive.css')}}" rel="stylesheet">
  <style>
    html {
      scroll-behavior: smooth;
    }

    .col-md-3 {
      padding: 10px;
    }

    a.btn.back-home:hover {
      color: #57cdff;
    }

    a.btn.bck:hover {
      color: #fff;
    }
  </style>
</head>

<body>
  <!--Start Preloader -->
  <!--End Preloader -->
  <!--Start Header-->
  <header class="" style="background: #f5f5f5;">
    <div class="p-4">
      <center> <img src="{{ asset('frontend/images/logo-cwc.png')}}" class="img-fluid"></center>

    </div>
  </header>
  <!-- Header End -->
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
  <!--start Hero Section  -->
  <section class="home-hero" id="home">
    <img src="{{ asset('frontend/images/banner.jpg')}}" class="img-fluid" />
  </section>
  <!--hero Section End-->
  <!--start home-about  -->
  <section class="home-about sec-pad r-bg-a" id="about">
    <div class="container">
      <div class="row justify-content-center">
        <div class="col-lg-10">
          <div class="about-content-home m-mb60 pera-block text-center">
            <h2> Regional Offices<span class="ree-tt-links"> Links</span>
              @if(Auth::user()->hasAnyRole(['SuperAdmin', 'CorporateOffice', 'Railtel']))
              <a href="{{route('cwc.region')}}" class="btn back-home bck"><span><i class="fa fa-home" aria-hidden="true"></i></span> Back to Home</a>
              @endif
            </h2>
          </div>
        </div>
      </div>
      <div class="row justify-content-center">
        <div class="col-lg-12 mt60">
          <div class="row">
            @foreach($warehouses as $warehouse)
            <div class="col-md-3">

              <a href="{{ route('cwc.links', ['slug' =>  $warehouse->wh_slug]) }}">
                {{ strtoupper($warehouse->wh_name) }}
              </a>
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
    </div>
  </footer>
  <!-- End footer section -->
</body>

</html>