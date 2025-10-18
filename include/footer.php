
<footer class="footer text-white">
    <div class="container">
        <div class="footer-content d-flex flex-column flex-md-row justify-content-between align-items-center">
            <div class="copyright mb-2 mb-md-0">
                <small>Copyright &copy; <?php echo date('Y'); ?></small>
            </div>
            <div class="designer-credit">
                <small>Designed with <span class="heart"></span> by Brand@Tch</small>
            </div>
          
        </div>
    </div>
</footer>

<style>
.footer {
    position: fixed;
    bottom: 0;
    width: 100%;
    background: linear-gradient(135deg, #c38fe0ff 0%, #3a065e 100%);
    padding: 0.2.5rem 0;
    z-index: 1000;
    box-shadow: 0 -2px 10px rgba(199, 144, 201, 0.56);
    transition: all 0.3s ease;
}

.footer:hover {
    background: linear-gradient(135deg, #6a0ba8 0%, #4a087a 100%);
}

.footer-content {
    max-width: 1200px;
    margin: 0 auto;
    padding: 0 15px;
}

.heart {
    color: #ff4d4d;
    animation: pulse 1.5s infinite;
}

@keyframes pulse {
    0% { transform: scale(1); }
    50% { transform: scale(1.3); }
    100% { transform: scale(1); }
}

.social-links a {
    color: white;
    text-decoration: none;
    transition: all 0.3s ease;
    display: inline-block;
    width: 30px;
    height: 30px;
    line-height: 30px;
    text-align: center;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.1);
}

.social-links a:hover {
    background: rgba(255, 255, 255, 0.2);
    transform: translateY(-3px);
}

/* Ensure content doesn't hide behind footer */
.main-content {
    padding-bottom: 80px; /* Adjust this value based on footer height */
}

@media (max-width: 768px) {
    .footer {
        padding: 0.6rem 0;
    }
    
    .footer-content {
        flex-direction: column;
        text-align: center;
    }
    
    .copyright, .designer-credit, .social-links {
        margin: 5px 0;
    }
    
    .main-content {
        padding-bottom: 100px;
    }

}

@media (max-width: 576px) {
    .footer small {
        font-size: 0.75rem;
    }
    
    .social-links a {
        width: 25px;
        height: 25px;
        line-height: 25px;
        font-size: 0.8rem;
        margin: 0 5px;
    }
    
    .main-content {
        padding-bottom: 90px;
    }
}


::-webkit-scrollbar {
  width: 2px;
}

</style>

<!-- Include Font Awesome for icons -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">